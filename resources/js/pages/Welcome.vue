<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    CalendarDays,
    FlaskConical,
    Workflow,
    House,
    ChevronUp,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Download,
    FilePlus2,
    Heart,
    Maximize2,
    Monitor,
    ShoppingBag,
    Package,
    X,
    ZoomIn,
    ZoomOut,
} from '@lucide/vue';
import {
    defineAsyncComponent,
    computed,
    nextTick,
    onUnmounted,
    ref,
} from 'vue';
import DayZeroWalkthrough from '@/components/DayZeroWalkthrough.vue';
import ExampleSchedule from '@/components/ExampleSchedule.vue';
import ExampleSheet from '@/components/ExampleSheet.vue';
import GoalInterpretation from '@/components/GoalInterpretation.vue';
import GuestPrivacy from '@/components/GuestPrivacy.vue';
import LaunchFilm from '@/components/LaunchFilm.vue';
import MagnifiedSheet from '@/components/MagnifiedSheet.vue';
import OrderReview from '@/components/OrderReview.vue';
import ReturningPlan from '@/components/ReturningPlan.vue';
import { landingSheet } from '@/composables/dayZero';
import { housingGoal, spanLabel } from '@/composables/planningBrief';
import { goalPreview, wigSuggestion } from '@/composables/wigSuggestion';
import { article, publications, studio, myProjects } from '@/routes';
import { download } from '@/routes/examples';
import { startExample } from '@/routes/studio';

const icons = {
    orders: ShoppingBag,
    website: Monitor,
    event: CalendarDays,
    product: Package,
    wedding: Heart,
    library: BookOpen,
    rad: FlaskConical,
    cicd: Workflow,
    pagibig: House,
};
type Example = {
    key: keyof typeof icons;
    score: string | null;
    title: string;
    goal: string;
    days: number;
    duration: string;
    tasks: number;
    elements: InstanceType<typeof ExampleSheet>['$props']['elements'];
};
const props = defineProps<{
    goalAI: { instructions: string; model: string | null };
    localProjects: boolean;
    orderReviews: {
        key: string;
        day: 14 | 21;
        score: string;
        elements: Example['elements'];
    }[];
    examples: Example[];
    activePlan: InstanceType<typeof ReturningPlan>['$props']['active'];
    hasWork: boolean;
    canResumeMap: boolean;
    sessionMinutes: number;
    missingPlan: boolean;
    currencies: string[];
}>();
const PlanningBrief = defineAsyncComponent(
    () => import('@/components/PlanningBrief.vue'),
);
const DayZeroBuilder = defineAsyncComponent(
    () => import('@/components/DayZeroBuilder.vue'),
);
const planning = ref(false);
const openingGoal = ref('');
const setupGoal = ref('');
const housing = computed(() => housingGoal(openingGoal.value));
const briefSeed = ref<ReturnType<typeof housingGoal>>(null);
const setupVersion = ref(0);
const setupStep = ref(1);
const focused = ref(false);
const conversation = ref<HTMLElement>();
function resumeConversation() {
    planning.value = true;
    nextTick(() => {
        const panel = conversation.value;
        panel?.scrollIntoView({ block: 'start' });
        panel
            ?.querySelector<HTMLElement>(
                'aside input,aside textarea,aside select,aside button',
            )
            ?.focus({ preventScroll: true });
    });
}
function startConversation(
    discovery = false,
    approved?: NonNullable<typeof briefSeed.value>,
) {
    const goal = openingGoal.value.trim();

    if (!goal) {
        return;
    }

    if (
        approved ||
        !setupVersion.value ||
        goal !== setupGoal.value.trim() ||
        (discovery && !briefSeed.value)
    ) {
        if (
            setupVersion.value &&
            !window.confirm(
                'Replace your unfinished guided plan? Cancel to keep your answers.',
            )
        ) {
            return;
        }

        setupVersion.value++;
        setupGoal.value = goal;
        briefSeed.value =
            approved ?? (discovery ? { goal } : housingGoal(goal));
        setupStep.value = 1;
        focused.value = window.matchMedia('(max-width: 820px)').matches;
    }

    resumeConversation();
}
function pauseConversation() {
    openingGoal.value = setupGoal.value;
    planning.value = false;
    nextTick(() => document.getElementById('opening-goal')?.focus());
}
const interpretation = computed(() => wigSuggestion(openingGoal.value.trim()));
const useBrief = computed(
    () =>
        !housing.value &&
        !interpretation.value &&
        (!setupVersion.value ||
            openingGoal.value.trim() !== setupGoal.value.trim() ||
            !!briefSeed.value),
);
const tour = ref<InstanceType<typeof DayZeroWalkthrough>>();
const index = ref(0);
const choices = ref<HTMLDivElement>();
function scrollChoices(direction: number) {
    const list = choices.value;

    if (list) {
        list.scrollBy({
            top: direction * (list.clientHeight - 12),
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)')
                .matches
                ? 'instant'
                : 'smooth',
        });
    }
}
const current = computed(() => props.examples[index.value]);
const orders = computed(() =>
    props.examples.find((example) => example.key === 'orders'),
);
const featured = computed(() => current.value.key === 'orders');
const reviewDay = ref<1 | 14 | 21>(1);
const sheet = computed(
    () =>
        (featured.value &&
            props.orderReviews.find((r) => r.day === reviewDay.value)) ||
        current.value,
);
const draft = computed(() =>
    housing.value
        ? {
              goal: housing.value.goal,
              target: housing.value.outcome?.target,
              measure: housing.value.outcome?.measure,
              days: undefined,
          }
        : goalPreview(openingGoal.value),
);
const displayed = computed(() =>
    draft.value && orders.value
        ? landingSheet(orders.value.elements, draft.value)
        : sheet.value.elements,
);
const title = computed(() =>
    draft.value ? 'Your Day 0 preview' : current.value.title,
);
const sheetTitle = computed(() =>
    featured.value && !draft.value
        ? title.value + ' · Day ' + reviewDay.value
        : title.value,
);
const viewer = ref<HTMLDialogElement>();
const zoom = ref(1);
const pane = ref<HTMLElement>();
async function enlarge(x = 0, y = 0) {
    zoom.value = 1;
    viewer.value?.showModal();
    await nextTick();
    const area = pane.value!;
    area.scrollTo(
        x * area.scrollWidth - area.clientWidth / 2,
        y * area.scrollHeight - area.clientHeight / 2,
    );
}
const busy = ref(false);
const opening = ref('');
let retryTimer: ReturnType<typeof setTimeout> | undefined;
onUnmounted(() => clearTimeout(retryTimer));
const error = ref('');
function step(by: number) {
    index.value =
        (index.value + by + props.examples.length) % props.examples.length;
}
const personalize = ref<HTMLDialogElement>();
const project = ref('');
const leader = ref('');
const objective = ref('');
const start = ref('');
const end = ref('');
const periodDays = ref<number | 'auto'>('auto');
const currencyCode = ref('USD');
const weekdays = ref(false);
const budget = ref<number | ''>('');
const ready = ref(false);
const activeForm = ref(false);
function localDay(date: Date) {
    return new Date(
        Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()),
    )
        .toISOString()
        .slice(0, 10);
}

function customize() {
    error.value = '';
    project.value = title.value;
    leader.value = '';
    objective.value = featured.value
        ? 'Reach 100 paid orders by the end of the launch.'
        : current.value.goal;
    const today = new Date();
    start.value = localDay(today);
    today.setDate(today.getDate() + current.value.days - 1);
    end.value = localDay(today);
    periodDays.value = featured.value ? 1 : 'auto';
    weekdays.value = false;
    currencyCode.value = current.value.key === 'pagibig' ? 'PHP' : 'USD';
    budget.value = '';
    ready.value = false;
    activeForm.value = true;
    personalize.value?.showModal();
    personalize.value?.querySelector('input')?.select();
}
function openExample(action: 'blank' | 'explore' | 'mine') {
    const blank = action === 'blank';

    if (busy.value || (action === 'mine' && !ready.value)) {
        return;
    }

    if (action === 'explore' && featured.value && props.canResumeMap) {
        router.visit(studio.url({ query: { mapDay: reviewDay.value } }));

        return;
    }

    if (
        !blank &&
        props.hasWork &&
        !window.confirm(
            'Replace the plan in this session and clear undo history? Cancel to return and export your current plan first.',
        )
    ) {
        return;
    }

    busy.value = true;
    error.value = '';
    const example = current.value;
    const key = action === 'explore' ? sheet.value.key : example.key;
    const freshDemo = action === 'explore' && !props.hasWork;
    opening.value = blank
        ? 'Opening a blank plan…'
        : 'Opening ' + example.title + '…';
    const payload = {
        replace: props.hasWork,
        blank,
        mode: action === 'mine' ? 'mine' : 'explore',
        ...(action === 'mine'
            ? {
                  project: project.value,
                  leader: leader.value,
                  objective: objective.value,
                  start_date: start.value,
                  end_date: end.value,
                  period_days: periodDays.value,
                  exclude_weekends: weekdays.value,
                  currency_code: currencyCode.value,
                  budget: budget.value === '' ? null : budget.value,
              }
            : {}),
    };

    function submit(retry: boolean) {
        let pendingRetry = false;
        function failed(status?: number) {
            if (
                freshDemo &&
                !retry &&
                (!status || [502, 503, 504].includes(status))
            ) {
                pendingRetry = true;
                opening.value = 'Reconnecting to ' + example.title + '…';
                retryTimer = setTimeout(() => submit(true), 1000);
            } else {
                error.value =
                    status === 429
                        ? 'Too many requests. Wait a minute and try again.'
                        : 'Could not confirm the plan opened. Check your connection and try again.';
            }

            return false;
        }

        router.post(
            startExample.url(key),
            { ...payload, retry },
            {
                onNetworkError: () => failed(),
                onHttpException: (response) => failed(response.status),
                onError: (errors) => {
                    error.value =
                        Object.values(errors)[0] ||
                        'Could not open the plan. Please try again.';
                },
                onFinish: () => {
                    if (!pendingRetry) {
                        busy.value = false;
                        opening.value = '';
                    }
                },
            },
        );
    }
    submit(false);
}
</script>
<template>
    <div class="landing min-h-dvh" :class="{ planning }">
        <Head title="OPPM Studio · One-page project plans" />
        <header class="border-b border-[#dae3df] bg-white">
            <div
                class="wrap flex min-h-17 flex-wrap items-center justify-between gap-3 py-2"
            >
                <div
                    class="flex items-center gap-2.5 text-lg font-bold tracking-tight"
                >
                    <svg
                        width="33"
                        height="33"
                        viewBox="0 0 30 30"
                        aria-hidden="true"
                    >
                        <rect width="30" height="30" rx="8" fill="#096758" />
                        <path
                            d="M7 8h16v14H7z M7 13h16 M13 13v9 M13 13l10 9 M13 22l10-9"
                            stroke="white"
                            stroke-width="1.45"
                            fill="none"
                        /></svg
                    >OPPM Studio
                </div>
                <nav
                    class="flex flex-wrap items-center gap-4 text-sm font-semibold"
                >
                    <Link
                        v-if="localProjects"
                        :href="myProjects()"
                        class="text-teal-800 hover:underline"
                        >My Projects</Link
                    >
                    <a
                        :href="publications.url()"
                        class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-teal-800 px-3 text-white hover:bg-teal-900 max-sm:text-xs"
                        ><BookOpen
                            class="hidden sm:block"
                            :size="16"
                            aria-hidden="true"
                        />Publications</a
                    >
                    <span
                        v-if="!hasWork"
                        class="hidden font-normal text-[#536862] sm:block"
                        >No account needed</span
                    >
                    <button
                        :disabled="busy"
                        class="blank"
                        aria-label="Start blank"
                        @click="openExample('blank')"
                    >
                        <FilePlus2 :size="16" /><span
                            class="max-[440px]:sr-only"
                            >Start blank</span
                        >
                    </button>
                </nav>
            </div>
        </header>
        <div v-show="!planning" class="wrap">
            <ReturningPlan :active="activePlan" :missing="missingPlan" />
        </div>
        <DayZeroWalkthrough
            ref="tour"
            :has-work="hasWork"
            :elements="orders.elements"
            v-if="orders"
            @start="
                reviewDay = 1;
                openExample('explore');
            "
        />
        <main
            v-if="setupVersion"
            v-show="planning"
            ref="conversation"
            class="wrap conversation"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-teal-900/10 bg-[#edf6f1] px-3 py-2 sm:px-5"
            >
                <h1
                    class="min-w-0 flex-1 truncate text-base font-semibold tracking-normal"
                    :title="setupGoal"
                >
                    {{ setupGoal || 'Your Day 0 plan' }}
                </h1>
                <div class="flex items-center gap-1 text-sm font-semibold">
                    <button
                        v-for="mode in briefSeed ? [] : ['Paper', 'Focus']"
                        :key="mode"
                        class="rounded-lg px-3 py-2 aria-pressed:bg-teal-900 aria-pressed:text-white"
                        :aria-pressed="focused === (mode === 'Focus')"
                        @click="focused = mode === 'Focus'"
                    >
                        {{ mode }}
                    </button>
                    <button
                        title="Keep your answers while this page stays open"
                        class="px-2 py-2 underline underline-offset-4"
                        @click="pauseConversation"
                    >
                        Pause
                    </button>
                </div>
            </div>
            <PlanningBrief
                v-if="briefSeed"
                :key="setupVersion"
                :seed="briefSeed"
                :has-work="!!hasWork"
            />
            <DayZeroBuilder
                v-else
                :key="setupVersion"
                v-model="setupStep"
                :initial-goal="setupGoal"
                :focus="focused"
                :has-work="!!hasWork"
                inline
                @goal-change="setupGoal = $event"
            />
        </main>
        <form
            v-show="!planning"
            v-if="orders"
            class="wrap mt-5 rounded-2xl border border-teal-900/15 bg-[#edf6f1] p-5 sm:p-7"
            @submit.prevent="startConversation(useBrief)"
        >
            <label
                for="opening-goal"
                class="block text-2xl font-semibold tracking-tight text-teal-950 sm:text-3xl"
                >What do you want to accomplish?</label
            >
            <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                <input
                    id="opening-goal"
                    v-model="openingGoal"
                    maxlength="180"
                    required
                    aria-describedby="opening-help"
                    placeholder="I want to sell 100 shirts in 30 days"
                    class="min-w-0 flex-1 rounded-lg border border-teal-900/35 bg-white p-3 text-base text-teal-950 placeholder:text-slate-500"
                />
                <button
                    type="submit"
                    :disabled="!openingGoal.trim()"
                    class="flex items-center justify-center gap-2 rounded-lg bg-teal-900 px-5 py-3 font-semibold text-white hover:bg-teal-800 disabled:opacity-70"
                >
                    {{
                        setupVersion && openingGoal.trim() === setupGoal.trim()
                            ? briefSeed
                                ? 'Resume my brief'
                                : 'Resume my plan'
                            : housing || useBrief
                              ? 'Start planning brief'
                              : 'Let’s build your plan'
                    }}
                    <ArrowRight :size="18" aria-hidden="true" />
                </button>
            </div>
            <p
                id="opening-help"
                aria-live="polite"
                class="mt-2 text-sm text-teal-900"
            >
                {{
                    housing?.duration
                        ? 'You’re aiming for ' +
                          housing.outcome?.target +
                          ' ' +
                          housing.outcome?.measure +
                          ' in ' +
                          spanLabel(housing.duration) +
                          '. Start to send your goal to Studio for assessment.'
                        : openingGoal.trim() && useBrief
                          ? 'Start to send your goal to Studio. Review the questions, then build an editable Day 0 draft.'
                          : interpretation?.summary ||
                            'Start with one sentence. We’ll build your printable plan one question at a time.'
                }}
            </p>
            <GoalInterpretation
                v-if="openingGoal.trim() && goalAI"
                :goal="openingGoal.trim()"
                :config="goalAI"
                @accept="(brief) => startConversation(true, brief)"
            />
            <button
                v-if="openingGoal.trim() && !housing && !useBrief"
                type="button"
                class="mt-3 text-sm font-semibold text-teal-900 underline"
                @click="startConversation(true)"
            >
                Plan with Studio · Send this goal for assessment and a Day 0
                draft
            </button>
            <button
                v-if="
                    setupVersion &&
                    (!openingGoal.trim() ||
                        openingGoal.trim() !== setupGoal.trim())
                "
                type="button"
                class="mt-3 text-sm font-semibold text-teal-900 underline"
                @click="resumeConversation"
            >
                Resume previous answers
            </button>
        </form>
        <main
            v-show="!planning"
            class="wrap stage"
            :class="{ 'live-preview': draft }"
        >
            <section v-if="draft" class="hidden lg:block">
                <h1>Your plan,<br /><em>taking shape.</em></h1>
                <p class="mt-5 text-lg text-teal-950">
                    {{
                        housing
                            ? 'What counts as a completed housing unit?'
                            : interpretation?.question ||
                              'Include a quantity and a deadline to see your target and timeline.'
                    }}
                </p>
                <p v-if="housing" class="mt-3 text-sm text-slate-600">
                    Start a brief to clarify timing, approvals and capacity
                    before scheduling work.
                </p>
                <p v-else class="mt-3 text-sm text-slate-600">
                    Choose “Let’s build your plan” to continue. Your starting
                    count and tasks are still open.
                </p>
            </section>
            <section v-else>
                <h1 v-if="featured">On schedule. <em>Off target.</em></h1>
                <h1 v-else>Your project,<br /><em>on one page.</em></h1>
                <div v-if="featured" class="intro">
                    <span
                        class="mb-2 block font-semibold text-balance text-[#183d37]"
                        >One page. One goal. Everyone accountable.</span
                    >
                    <button
                        class="mb-2 block rounded-lg bg-teal-900 px-4 py-2 font-semibold text-white"
                        @click="tour?.open()"
                    >
                        ▶ Watch a project take shape
                    </button>
                    <LaunchFilm cut="executive" />
                    <a
                        class="inline-block font-semibold text-teal-800 underline underline-offset-4"
                        :href="article.url()"
                        >Read the story →</a
                    >
                </div>
                <p v-else class="intro">
                    Pick an example to see how tasks, dates, people and risks
                    fit together.
                </p>
                <div class="mb-2 flex items-center justify-between">
                    <h2
                        class="text-xs font-bold tracking-[.15em] text-[#526b67] uppercase"
                    >
                        Demo projects · {{ examples.length }}
                    </h2>
                    <div class="flex gap-1 max-[681px]:hidden">
                        <button
                            v-for="direction in [-1, 1]"
                            :key="direction"
                            class="grid size-9 place-items-center rounded-full border border-[#c9ded6] text-teal-800 hover:bg-teal-50"
                            :aria-label="
                                direction === 1
                                    ? 'Scroll projects down'
                                    : 'Scroll projects up'
                            "
                            aria-controls="demo-list"
                            @click="scrollChoices(direction)"
                        >
                            <component
                                :is="direction === 1 ? ChevronDown : ChevronUp"
                                :size="17"
                            />
                        </button>
                    </div>
                </div>
                <div
                    ref="choices"
                    id="demo-list"
                    class="choices"
                    role="group"
                    aria-label="Demo projects"
                >
                    <button
                        v-for="(demo, i) in examples"
                        :key="demo.key"
                        :aria-pressed="index === i"
                        @click="index = i"
                    >
                        <component
                            :is="icons[demo.key]"
                            :size="20"
                            :stroke-width="1.8"
                        />
                        {{ demo.title
                        }}<ChevronRight class="ml-auto" :size="17" />
                    </button>
                </div>
                <div class="picker">
                    <button aria-label="Previous project" @click="step(-1)">
                        <ChevronLeft :size="18" />
                    </button>
                    <select aria-label="Demo project" v-model="index">
                        <option
                            v-for="(demo, i) in examples"
                            :key="demo.key"
                            :value="i"
                        >
                            {{ demo.title }}
                        </option>
                    </select>
                    <button aria-label="Next project" @click="step(1)">
                        <ChevronRight :size="18" />
                    </button>
                </div>
            </section>
            <section class="preview">
                <div
                    class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6"
                >
                    <div aria-live="polite">
                        <h2
                            class="text-base font-bold tracking-tight sm:text-lg"
                        >
                            {{ title }}
                        </h2>
                        <p v-if="draft" class="text-sm text-teal-800">
                            {{ draft.measure || 'Goal' }} ·
                            {{ draft.target ?? 'Add a target' }} ·
                            {{
                                housing?.duration
                                    ? spanLabel(housing.duration)
                                    : draft.days
                                      ? draft.days +
                                        (draft.days === 1 ? ' day' : ' days')
                                      : 'Add a deadline'
                            }}
                        </p>
                        <p v-else class="text-xs text-[#58716a]">
                            {{ current.tasks }} tasks &nbsp;·&nbsp;
                            {{ current.duration
                            }}<span v-if="featured"> · Simulation</span>
                        </p>
                    </div>
                    <button
                        class="expand"
                        aria-label="Enlarge plan"
                        @click="enlarge()"
                    >
                        <Maximize2 :size="17" /><span class="hidden sm:inline"
                            >Enlarge</span
                        >
                    </button>
                </div>
                <OrderReview
                    v-if="featured && !draft"
                    v-model="reviewDay"
                    :score="sheet.score"
                    :busy="busy"
                />
                <div class="desk">
                    <MagnifiedSheet
                        :title="sheetTitle"
                        :elements="displayed"
                        @enlarge="enlarge"
                    />
                </div>
                <div
                    v-if="draft"
                    class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                >
                    <span>Previewed in this browser.</span
                    ><button
                        class="font-semibold text-teal-900 underline"
                        @click="openingGoal = ''"
                    >
                        Clear and show demos
                    </button>
                </div>
                <div v-else class="actions">
                    <a
                        :href="download.url([sheet.key, 'pdf'])"
                        aria-label="Download PDF"
                        class="pdf inline-flex items-center gap-2 font-semibold hover:underline"
                        ><Download :size="16" /> <span>Download PDF</span></a
                    >
                    <div class="paths">
                        <button
                            class="expand"
                            :disabled="busy"
                            @click="openExample('explore')"
                        >
                            Explore the demo
                        </button>
                        <button class="use" :disabled="busy" @click="customize">
                            Make it mine <ArrowRight :size="17" />
                        </button>
                    </div>
                </div>
                <GuestPrivacy landing :disabled="busy" />
            </section>
            <div v-if="!draft" class="under">
                <p aria-live="polite">{{ current.goal }}</p>
                <a
                    :href="download.url([sheet.key, 'yaml'])"
                    class="shrink-0 font-semibold hover:underline"
                    >Download YAML</a
                >
            </div>
            <p role="status" class="text-sm font-semibold text-teal-800">
                {{ opening }}
            </p>
            <p v-if="error" role="alert" class="text-red-800">
                {{ error }}
                <Link :href="studio()" class="underline"
                    >Review current plan</Link
                >
            </p>
            <details
                v-if="current.key === 'pagibig'"
                class="col-span-full mt-5 rounded-xl border border-[#c9ded6] bg-white p-4 text-sm leading-relaxed"
            >
                <summary class="cursor-pointer font-semibold text-teal-800">
                    Buyer’s checklist · Documents, submission and signing
                </summary>
                <div class="mt-4 grid gap-5 md:grid-cols-3">
                    <section>
                        <h3 class="font-semibold">Before reserving</h3>
                        Confirm the project and financing route with Pag-IBIG.
                        Ask the developer for the full price, equity schedule,
                        other fees and written cancellation and refund terms.
                        Keep the signed reservation and official receipt. Ask
                        whether a seminar or identity check is required.
                    </section>
                    <section>
                        <h3 class="font-semibold">Prepare your file</h3>
                        For this locally employed buyer, prepare two original
                        housing loan applications with recent 1 × 1 photos, a
                        copy of both sides of a signed government ID, proof of
                        income such as a certificate of employment and
                        compensation, and notarized Borrower’s Conformity. Check
                        additional spouse or co-borrower requirements.
                    </section>
                    <section>
                        <h3 class="font-semibold">Submit and follow up</h3>
                        If asked to upload ID or income proof, verify the portal
                        with the developer first. Never put scans in Studio.
                        Keep originals for filing and validation. If approved,
                        review the amount, conditions, payment dates,
                        disclosure, loan agreement and promissory note before
                        signing. Inspect before accepting the home.
                    </section>
                </div>
                <p class="mt-4">
                    Confirm the latest requirements with Pag-IBIG. See the
                    regular developer
                    <a
                        class="underline"
                        href="https://www.pagibigfund.gov.ph/document/pdf/dlforms/housingrelated/HLF738_RegularDeveloperHousingLoanAvailment_V03.pdf"
                        target="_blank"
                        rel="noopener noreferrer"
                        >application checklist</a
                    >
                    and
                    <a
                        class="underline"
                        href="https://www.pagibigfund.gov.ph/document/pdf/dlforms/housingrelated/HLF739_RegularDeveloperReleaseLoanProceeds_V03.pdf"
                        target="_blank"
                        rel="noopener noreferrer"
                        >loan release checklist</a
                    >.
                </p>
            </details>
            <details
                class="col-span-full mt-5 border-t border-[#dae3df] pt-4 text-sm leading-relaxed text-[#405953]"
            >
                <summary class="cursor-pointer font-semibold text-teal-800">
                    Where does my plan go?
                </summary>
                <p class="mt-3">
                    Studio processes edits, previews, YAML imports and PDF
                    exports on the server. Your guest session expires after
                    {{ sessionMinutes }} minutes of inactivity. Expiry ends
                    access. Server records may remain until cleanup.
                </p>
                <p class="mt-2">
                    This browser can keep one encrypted draft until you replace
                    it, delete it or clear site data. Anyone using the same
                    browser profile can see its title and progress and restore
                    it. On a shared device, turn off autosave and delete your
                    copy under Local draft. Deleting the copy leaves the current
                    session open.
                </p>
                <p class="mt-2">
                    Keep IDs and financial records out of your plan. An exported
                    YAML file contains readable project data. Review any AI
                    prompt before sharing it with your provider.
                </p>
            </details>
        </main>
        <dialog
            ref="personalize"
            aria-labelledby="mine-title"
            class="m-auto w-[1000px] max-w-[96vw] rounded-2xl bg-white text-[#143b35] backdrop:bg-[#102d29]/60"
            @cancel="busy && $event.preventDefault()"
            @close="
                error = '';
                activeForm = false;
            "
        >
            <form class="mine" @submit.prevent="openExample('mine')">
                <h2 id="mine-title" class="text-2xl font-bold tracking-tight">
                    Make it mine
                </h2>
                <p v-if="featured" class="text-sm">
                    Start with the Day 1 plan. Your copy opens with no work
                    marked complete.
                </p>
                <div class="personal-grid">
                    <div class="fields">
                        <label
                            >Project name<input
                                v-model="project"
                                required
                                maxlength="64"
                                pattern=".*\S.*"
                                autofocus
                        /></label>
                        <label
                            >Project leader<input
                                v-model="leader"
                                required
                                maxlength="36"
                                pattern=".*\S.*"
                                placeholder="Your name"
                        /></label>
                        <label
                            >Project objective<textarea
                                v-model="objective"
                                required
                                rows="2"
                                maxlength="180"
                            />
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <label
                                >Start date<input
                                    v-model="start"
                                    type="date"
                                    required
                                    min="1000-01-01"
                                    max="9999-12-31"
                            /></label>
                            <label
                                >End date<input
                                    v-model="end"
                                    type="date"
                                    required
                                    :min="start"
                                    max="9999-12-31"
                            /></label>
                        </div>
                        <fieldset class="min-w-0">
                            <legend class="mb-1 text-sm font-semibold">
                                Time per column
                            </legend>
                            <div
                                class="grid grid-cols-3 rounded-lg border border-[#b8ccc6] p-1"
                            >
                                <button
                                    v-for="item in [
                                        {
                                            days: 'auto' as const,
                                            label: 'Auto',
                                        },
                                        { days: 1, label: 'Daily' },
                                        { days: 3, label: '3 days' },
                                        { days: 7, label: 'Weekly' },
                                        { days: 14, label: 'Fortnightly' },
                                        { days: 31, label: 'Monthly' },
                                    ]"
                                    :key="item.days"
                                    type="button"
                                    :aria-pressed="periodDays === item.days"
                                    class="rounded-md py-2 text-sm font-semibold aria-pressed:bg-[#135b4a] aria-pressed:text-white"
                                    @click="periodDays = item.days"
                                >
                                    {{ item.label }}
                                </button>
                            </div>
                        </fieldset>
                        <label class="skip"
                            ><input v-model="weekdays" type="checkbox" />Exclude
                            weekends</label
                        >
                        <div class="grid grid-cols-[6rem_1fr] gap-2">
                            <label
                                >Currency<select v-model="currencyCode">
                                    <option
                                        v-for="code in currencies"
                                        :key="code"
                                    >
                                        {{ code }}
                                    </option>
                                </select></label
                            ><label
                                >Budget (optional)<input
                                    v-model.number="budget"
                                    type="number"
                                    inputmode="numeric"
                                    min="1"
                                    max="999999999"
                                    step="1"
                                    placeholder="Whole units"
                            /></label>
                        </div>
                        <p class="text-xs leading-relaxed text-[#50635f]">
                            {{
                                periodDays === 'auto'
                                    ? 'Auto aims for 24 columns or fewer.'
                                    : 'Up to 36 columns.'
                            }}
                            {{
                                periodDays === 7
                                    ? 'Weeks start on the first scheduled day.'
                                    : periodDays === 3 && weekdays
                                      ? 'Each block counts three working days.'
                                      : ''
                            }}
                            A budget adds a spending tracker. Studio autosaves
                            one plan in this browser unless disabled or a
                            different copy exists.
                        </p>
                    </div>
                    <ExampleSchedule
                        v-if="activeForm"
                        :example="current.key"
                        :original="current.duration"
                        :start="start"
                        :end="end"
                        :period-days="periodDays"
                        :weekdays="weekdays"
                        @ready="ready = $event"
                    />
                </div>
                <p v-if="error" role="alert" class="text-sm text-red-800">
                    {{ error }}
                </p>
                <div class="flex justify-end gap-3">
                    <button
                        type="button"
                        class="expand"
                        :disabled="busy"
                        @click="personalize?.close()"
                    >
                        Cancel</button
                    ><button
                        type="submit"
                        class="use"
                        :disabled="busy || !ready"
                    >
                        Create my plan <ArrowRight :size="16" />
                    </button>
                </div>
            </form>
        </dialog>
        <dialog
            ref="viewer"
            aria-label="Enlarged plan"
            class="m-auto w-[96vw] max-w-[96vw] rounded-xl bg-white text-[#143b35] backdrop:bg-[#102d29]/70"
        >
            <div class="flex items-center gap-2 p-3">
                <strong class="mr-auto text-sm">{{ title }}</strong>
                <button
                    class="expand"
                    aria-label="Zoom out"
                    :disabled="zoom <= 1"
                    @click="zoom -= 0.5"
                >
                    <ZoomOut :size="18" />
                </button>
                <button
                    class="expand"
                    aria-label="Zoom in"
                    :disabled="zoom >= 4"
                    @click="zoom += 0.5"
                >
                    <ZoomIn :size="18" />
                </button>
                <button
                    class="expand"
                    aria-label="Close preview"
                    @click="viewer?.close()"
                >
                    <X :size="19" />
                </button>
            </div>
            <OrderReview
                v-if="featured && !draft"
                v-model="reviewDay"
                :score="sheet.score"
                :busy="busy"
            />
            <div
                ref="pane"
                :class="featured ? 'max-h-[60dvh]' : 'max-h-[78dvh]'"
                class="overflow-auto bg-slate-100 p-2"
                tabindex="0"
            >
                <div
                    class="mx-auto"
                    :style="{ width: zoom * 100 + '%', minWidth: '760px' }"
                >
                    <ExampleSheet :title="sheetTitle" :elements="displayed" />
                </div>
            </div>
        </dialog>
    </div>
</template>
<style scoped>
.landing {
    background: #fafbf8;
    color: #163832;
    color-scheme: light;
    font-family: 'Instrument Sans', Arial, sans-serif;
}
.wrap {
    width: min(91%, clamp(1060px, 123vh, 1360px));
    margin: auto;
}
.conversation.wrap {
    width: min(96%, 1440px);
    margin: 14px auto;
    border-radius: 16px;
    border: 1px solid #d4dfda;
    overflow: clip;
    background: white;
}
.conversation h1 {
    font-size: 18px;
    letter-spacing: -0.02em;
    line-height: 1.4;
}
@media (max-width: 640px) {
    .conversation h1 {
        flex-basis: 100%;
        font-size: 16px;
    }
}
@media print {
    :global(body:has(.planning)) {
        page: day-zero;
    }
    .planning > header,
    .conversation > div:first-child {
        display: none;
    }
    .planning {
        min-height: 0;
        background: white;
    }
    .conversation.wrap {
        border: none;
        margin: 0;
        width: 100%;
        overflow: visible;
    }
}
.stage {
    display: grid;
    grid-template-columns: 29% 1fr;
    column-gap: 5%;
    align-items: center;
    padding: clamp(22px, 3.5vh, 50px) 0 24px;
}
h1 {
    font-size: clamp(43px, min(4.4vw, 6.5vh), 64px);
    line-height: 1.04;
    letter-spacing: -0.065em;
    font-weight: 650;
}
h1 em {
    white-space: nowrap;
    font-family: Georgia, serif;
    font-weight: 400;
    color: #087361;
    letter-spacing: -0.054em;
}
.intro {
    max-width: 33ch;
    line-height: 1.55;
    color: #50635f;
    margin: 20px 0 36px;
    font-size: clamp(16px, 1.22vw, 19px);
}
button,
select {
    cursor: pointer;
}
button:disabled {
    opacity: 0.5;
    cursor: default;
}
:focus-visible {
    outline: 3px solid #167ed3;
    outline-offset: 2px;
}
.blank,
.expand,
.use,
.picker button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    border: 1px solid #d3dedb;
    border-radius: 9px;
    padding: 0 14px;
    font-weight: 600;
    background: white;
}
.blank:hover,
.expand:hover,
.picker button:hover {
    background: #edf6f2;
}
.choices {
    max-height: 19rem;
    overflow-y: auto;
    overscroll-behavior-y: contain;
    scrollbar-color: #83b8ad #eef4f1;
    scrollbar-width: thin;
    padding: 4px;
    display: grid;
    gap: 6px;
}
.choices button {
    display: flex;
    text-align: left;
    align-items: center;
    gap: 14px;
    padding: 15px 16px;
    border-radius: 12px;
    border: 1px solid transparent;
    font-size: clamp(15px, 1.13vw, 18px);
    font-weight: 550;
    color: #405953;
}
.choices button:hover {
    background: #f0f4ee;
}
.choices button[aria-pressed='true'] {
    background: #dff2ea;
    border-color: #a8d9c6;
    color: #075c4c;
    font-weight: 700;
}
.picker {
    display: none;
}
.preview {
    min-width: 0;
    background: white;
    border: 1px solid #d4dfda;
    border-radius: 18px;
    overflow: hidden;
    box-shadow:
        0 18px 48px -24px #173e372e,
        0 2px 4px #173e3706;
}
.expand {
    font-size: 13px;
    padding: 0 11px;
}
.live-preview .desk {
    padding: clamp(8px, 1vw, 16px);
}
.live-preview.stage {
    padding-top: 14px;
}
@media (prefers-reduced-motion: no-preference) {
    .live-preview .desk :deep(svg text[fill='#006750']) {
        animation: ink 0.22s ease-out;
    }
    @keyframes ink {
        from {
            opacity: 0.3;
        }
        to {
            opacity: 1;
        }
    }
}
.desk {
    background-color: #e9f0ed;
    background-image: radial-gradient(#cad8d3 0.8px, transparent 1px);
    background-size: 14px 14px;
    padding: clamp(14px, 2vw, 32px);
    border-block: 1px solid #dae4df;
}
.paths {
    display: flex;
    gap: 10px;
}
.paths .expand {
    font-size: inherit;
}
.mine {
    padding: clamp(18px, 4vw, 30px);
    display: grid;
    gap: 15px;
}
.personal-grid {
    display: grid;
    grid-template-columns: 0.91fr 1.09fr;
    align-items: start;
    gap: 24px;
}
.fields {
    display: grid;
    gap: 13px;
    min-width: 0;
}
.mine label.skip {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
}
.mine .skip input {
    width: 18px;
    height: 18px;
    accent-color: #096758;
}
.mine input[type='date'] {
    min-width: 0;
    padding-inline: 6px;
}
.mine label {
    min-width: 0;
    display: grid;
    gap: 5px;
    font-size: 14px;
    font-weight: 600;
}
.mine input,
.mine select,
.mine textarea {
    border: 1px solid #b8ccc6;
    border-radius: 7px;
    padding: 9px 12px;
    width: 100%;
    font-size: 16px;
    font-weight: 400;
}
@media (hover: hover) and (pointer: fine) {
    .desk::after {
        content: 'Hover to magnify · Click to enlarge';
        display: block;
        text-align: center;
        color: #405953;
        font-size: 12px;
        margin: 8px 0 -15px;
    }
}
.actions,
.under {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    font-size: 14px;
}
.actions {
    padding: 15px 24px;
}
.use {
    background: #096758;
    color: white;
    border: 0;
    padding: 0 20px;
    min-height: 46px;
}
.use:hover {
    background: #074f45;
}
.under {
    grid-column: 2;
    margin-top: 18px;
    color: #526b67;
}
.under p {
    max-width: 62ch;
}
@media (min-width: 1024px) {
    .stage > section:first-child {
        container-type: inline-size;
    }
    h1 {
        font-size: min(16cqw, 64px);
    }
    h1 em {
        display: block;
    }
}
@media (min-width: 1024px) and (max-height: 820px) {
    .stage {
        grid-template-columns: 32% 1fr;
    }
    .desk {
        padding: 12px 18px;
    }
    .actions {
        padding: 10px 18px;
    }
    .intro {
        margin: 14px 0 24px;
    }
    .choices button {
        padding: 12px;
    }
}
@media (max-width: 1023px) {
    .stage {
        display: block;
        padding-top: 26px;
        max-width: 810px;
    }
    h1 {
        font-size: clamp(32px, 6.2vw, 52px);
    }
    h1 br {
        display: none;
    }
    h1 em {
        margin-left: 0.18em;
    }
    .intro {
        max-width: none;
        margin: 10px 0 21px;
    }
    .choices {
        display: flex;
        flex-wrap: wrap;
        max-height: 104px;
        margin-bottom: 16px;
    }
    .choices button {
        min-height: 45px;
        flex: 1 0 30%;
        justify-content: center;
        padding: 11px;
        white-space: nowrap;
        gap: 8px;
        font-size: 14px;
        border-color: #dae3df;
    }
    .choices button svg:last-child {
        display: none;
    }
}
@media (max-width: 680px) {
    .wrap {
        width: 92%;
    }
    .choices {
        display: none;
    }
    .picker {
        display: flex;
        gap: 7px;
        margin-bottom: 14px;
    }
    .picker button {
        padding: 0;
        width: 42px;
        min-height: 44px;
    }
    .picker select {
        min-width: 0;
        flex: 1;
        border-radius: 9px;
        border: 1px solid #a8d9c6;
        background: #dff2ea;
        padding: 0 8px;
        font-weight: 600;
        font-size: 15px;
    }
    .intro {
        font-size: 15px;
        margin: 9px 0 18px;
    }
    h1 {
        font-size: clamp(25px, 7.8vw, 39px);
    }
    .paths {
        flex: 1;
        gap: 6px;
    }
    .paths button {
        padding: 0 6px;
        flex: 1;
        white-space: nowrap;
    }
    .pdf span {
        display: none;
    }
    .pdf {
        justify-content: center;
        width: 32px;
        height: 44px;
    }
    .actions {
        padding: 12px;
        gap: 5px;
        font-size: 12px;
    }
    .use {
        padding: 0 10px;
        gap: 4px;
    }
    .under {
        display: grid;
        margin-top: 14px;
        font-size: 13px;
        gap: 8px;
    }
    .blank {
        min-width: 44px;
        min-height: 44px;
        padding: 0 8px;
        font-size: 12px;
        gap: 4px;
    }
    nav {
        gap: 8px;
    }
}
@media (max-width: 370px) {
    header .wrap {
        flex-wrap: wrap;
        height: auto;
        min-height: 66px;
        padding-block: 10px;
    }
    .actions {
        flex-wrap: wrap;
        justify-content: center;
        gap: 4px;
    }
    .paths button {
        white-space: normal;
    }
}
@media (max-width: 759px) {
    .personal-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }
    .mine {
        padding: 16px;
        gap: 12px;
        grid-template-columns: minmax(0, 1fr);
    }
    .fields {
        gap: 10px;
    }
    .mine input[type='date'] {
        font-size: 14px;
    }
    .mine .use {
        padding-inline: 12px;
    }
}
</style>
