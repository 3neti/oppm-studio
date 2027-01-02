<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import GoalDraft from '@/components/GoalDraft.vue';
import ProvisionalPreview from '@/components/ProvisionalPreview.vue';
import ResearchHandoff from '@/components/ResearchHandoff.vue';
import { downloadBlob } from '@/composables/organizationProfiles';
import {
    briefYaml,
    prepareBrief,
    spanLabel,
} from '@/composables/planningBrief';
import type {
    BriefQuestion,
    BriefAnswers,
    PlanningBrief,
} from '@/composables/planningBrief';
import { assess } from '@/routes/planning';
const props = defineProps<{ seed: PlanningBrief; hasWork: boolean }>();
const building = ref(false);
const answers = ref<BriefAnswers>({});
type Assessment = {
    brief: PlanningBrief;
    questions: BriefQuestion[];
    next_question: BriefQuestion | null;
    missing: string[];
    remaining: number | null;
    required_pace: { value: number; unit: string } | null;
    dependencies: string[];
    research_guidance?: string;
    feasibility: {
        monthly_capacity: number;
        projected_total: number;
        shortfall: number;
        months_needed: number | null;
        actions: string[];
        assumption: string;
    } | null;
};
const assessment = ref<Assessment>();
const busy = ref(false);
const error = ref('');
const questions = computed(() => assessment.value?.questions ?? []);
const index = ref(0);
const current = computed(() => questions.value[index.value]);
const field = ref('');
const unsaved = computed(
    () =>
        current.value &&
        field.value.trim() !== (answers.value[current.value.key] ?? ''),
);
const heading = ref<HTMLElement>();
const brief = computed(
    () => assessment.value?.brief ?? { goal: props.seed.goal },
);
const months = computed(() => {
    const duration = brief.value.duration;

    if (!duration) {
        return 0;
    }

    return duration.unit === 'year'
        ? duration.value * 12
        : duration.unit === 'month'
          ? duration.value
          : 0;
});
const yaml = computed(() => briefYaml(brief.value));
const missing = computed(() => assessment.value?.missing ?? []);
async function update(
    next: BriefAnswers,
    position: number,
    revised?: PlanningBrief,
) {
    if (busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        const response = await fetch(assess.url(), {
            method: 'POST',
            credentials: 'omit',
            headers: {
                'Content-Type': 'application/yaml',
                Accept: 'application/json',
            },
            body: briefYaml(
                revised ??
                    prepareBrief(
                        assessment.value?.brief.discovery
                            ? assessment.value.brief
                            : { goal: props.seed.goal },
                        next,
                    ),
            ),
            signal: AbortSignal.timeout(12000),
        });

        if (!response.ok) {
            throw new Error();
        }

        assessment.value = await response.json();
        answers.value = next;
        const focus = assessment.value?.next_question?.key;
        go(
            revised && focus
                ? questions.value.findIndex((q) => q.key === focus)
                : position,
        );
    } catch {
        error.value =
            'Assessment unavailable. Your recorded answers are unchanged.';
    } finally {
        busy.value = false;
    }
}
void update({}, 0);
function go(i: number) {
    index.value = i;
    field.value = answers.value[current.value?.key] ?? '';
    nextTick(() => heading.value?.focus());
}
function advance(skip = false) {
    const q = current.value;

    if (!q) {
        return;
    }

    const answer = field.value.trim();

    if (!skip && !answer) {
        return;
    }

    if (!skip) {
        const next = { ...answers.value };

        if (q.key === 'completion' && answers.value.completion !== answer) {
            delete next.baseline;
        }

        if (q.key === 'approvals' && answer === 'ready') {
            delete next.approval_plan;
        }

        if (
            [
                'completion',
                'baseline',
                'crews',
                'units_per_crew_month',
            ].includes(q.key) &&
            answer !== answers.value[q.key]
        ) {
            delete next.recovery;
        }

        next[q.key] = answer;
        void update(next, index.value + 1);

        return;
    }

    go(index.value + 1);
}
function attachResearch(incoming: PlanningBrief) {
    const merged = { ...brief.value, discovery: incoming.discovery };

    if (incoming.duration) {
        merged.duration = incoming.duration;
    }

    void update(answers.value, index.value, merged);
}
function download() {
    downloadBlob(
        new Blob([yaml.value], { type: 'application/yaml' }),
        'planning-brief.yaml',
    );
}
</script>
<template>
    <div class="grid gap-5 p-4 text-sm sm:p-6 lg:grid-cols-[1.35fr_1fr]">
        <p v-if="error" role="alert">
            {{ error }}
            <button
                type="button"
                class="underline"
                @click="assessment ? advance() : update({}, 0)"
            >
                Retry
            </button>
        </p>
        <p v-if="!assessment && busy" role="status">Assessing your goal…</p>
        <GoalDraft
            v-if="building && assessment"
            :brief="brief"
            :has-work="hasWork"
            @back="building = false"
        />
        <template v-else-if="assessment">
            <section :inert="busy">
                <p
                    class="mb-2 text-xs font-bold tracking-widest text-teal-700 uppercase"
                >
                    Planning brief · {{ missing.length }} open
                </p>
                <button
                    type="button"
                    class="primary mb-4"
                    :disabled="busy || !!unsaved"
                    @click="building = true"
                >
                    Build Day 0 OPPM
                </button>
                <p v-if="unsaved" class="mb-3 text-sm text-teal-800">
                    Select Continue to include this answer in your draft.
                </p>
                <h2
                    ref="heading"
                    tabindex="-1"
                    class="text-2xl font-semibold tracking-tight text-teal-950 outline-none"
                    id="brief-question"
                >
                    {{
                        current?.prompt ??
                        (missing.length
                            ? 'Your brief has open questions.'
                            : 'Your brief is ready for review.')
                    }}
                </h2>
                <form
                    v-if="current"
                    :key="current.key"
                    class="mt-4 grid gap-4"
                    @submit.prevent="advance()"
                >
                    <p id="brief-help">{{ current.hint }}</p>
                    <fieldset
                        v-if="current.options"
                        class="grid gap-2"
                        aria-labelledby="brief-question"
                        aria-describedby="brief-help"
                    >
                        <label
                            v-for="option in current.options"
                            :key="option"
                            class="flex cursor-pointer items-center gap-3 rounded-lg border border-teal-900/20 p-3 has-checked:border-teal-700 has-checked:bg-teal-50"
                        >
                            <input
                                type="radio"
                                v-model="field"
                                :value="option"
                                name="choice"
                                class="accent-teal-800"
                            />{{
                                option.charAt(0).toUpperCase() + option.slice(1)
                            }}
                        </label>
                    </fieldset>
                    <input
                        v-else-if="
                            current.key === 'crews' ||
                            current.key === 'units_per_crew_month'
                        "
                        v-model="field"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]{1,5}"
                        maxlength="5"
                        aria-labelledby="brief-question"
                        aria-describedby="brief-help"
                        required
                    />
                    <input
                        v-else-if="current.key === 'baseline'"
                        v-model="field"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]{1,9}"
                        maxlength="9"
                        title="Enter a whole number up to nine digits."
                        aria-labelledby="brief-question"
                        aria-describedby="brief-help"
                        required
                    />
                    <input
                        v-else-if="current.key === 'start_date'"
                        v-model="field"
                        type="date"
                        min="0001-01-01"
                        max="9999-12-31"
                        aria-labelledby="brief-question"
                        aria-describedby="brief-help"
                        required
                    />
                    <textarea
                        v-else
                        v-model="field"
                        :maxlength="current.key === 'project_leader' ? 36 : 240"
                        rows="3"
                        aria-labelledby="brief-question"
                        aria-describedby="brief-help"
                        required
                    />
                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            class="primary"
                            type="submit"
                            :disabled="!field.trim()"
                        >
                            Continue →
                        </button>
                        <button type="button" @click="advance(true)">
                            {{
                                answers[current.key]
                                    ? 'Keep answer'
                                    : 'Leave open'
                            }}
                        </button>
                        <button
                            v-if="index"
                            type="button"
                            @click="go(index - 1)"
                        >
                            Back
                        </button>
                    </div>
                </form>
                <p v-else class="mt-3">
                    <button
                        v-if="assessment.next_question"
                        type="button"
                        class="block font-semibold underline"
                        @click="
                            go(
                                questions.findIndex(
                                    (q) =>
                                        q.key ===
                                        assessment?.next_question?.key,
                                ),
                            )
                        "
                    >
                        {{ assessment.next_question.prompt }}
                    </button>
                    Review your answers below. Share the brief with your AI
                    assistant and the Agent Guide to prepare a proposed plan.
                    Confirm the schedule and owners before importing a full
                    OPPM.
                </p>
                <div class="mt-6 rounded-xl bg-teal-950 p-4 text-white">
                    <p class="text-xs tracking-wider text-teal-100 uppercase">
                        From your goal
                    </p>
                    <p v-if="assessment.research_guidance" class="mt-2">
                        {{ assessment.research_guidance }}
                    </p>
                    <p v-else class="mt-1 text-xl font-semibold">
                        {{ seed.outcome?.target }} {{ seed.outcome?.measure }} ·
                        {{ seed.duration && spanLabel(seed.duration) }}
                    </p>
                    <p v-if="assessment.required_pace" class="mt-2">
                        {{ assessment.remaining }} remaining
                        <span v-if="assessment.remaining">
                            · {{ assessment.required_pace.value }} per
                            {{ assessment.required_pace.unit }} on average</span
                        >
                    </p>
                    <div
                        v-if="assessment.feasibility"
                        class="mt-3 border-t border-white/30 pt-3"
                        aria-live="polite"
                    >
                        <h3
                            class="text-lg font-bold"
                            :class="
                                assessment.feasibility.shortfall
                                    ? 'text-amber-200'
                                    : 'text-teal-100'
                            "
                        >
                            {{
                                assessment.feasibility.shortfall
                                    ? assessment.feasibility.shortfall +
                                      '-unit shortfall'
                                    : 'Capacity covers the target'
                            }}
                        </h3>
                        <p>
                            {{ assessment.feasibility.monthly_capacity }} units
                            per month ·
                            {{ assessment.feasibility.projected_total }}
                            projected by deadline
                        </p>
                        <ol
                            v-if="
                                assessment.feasibility.actions.length &&
                                current?.key !== 'recovery'
                            "
                            class="mt-2 list-decimal space-y-1 pl-5"
                        >
                            <li
                                v-for="action in assessment.feasibility.actions"
                                :key="action"
                            >
                                {{ action }}
                            </li>
                        </ol>
                        <p class="mt-2 text-xs text-teal-100">
                            {{ assessment.feasibility.assumption }}
                        </p>
                    </div>
                    <p
                        v-if="assessment.dependencies.includes('approvals')"
                        class="mt-2 text-amber-200"
                    >
                        Approvals remain a dependency. Verify timing before
                        committing.
                    </p>
                </div>
                <p class="mt-4 text-xs">
                    Continue sends your brief to Studio for assessment. Answers
                    stay in this tab. Download before leaving. Build Day 0 to
                    review a proposed schedule and download an editable plan.
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <button type="button" class="primary" @click="download">
                        Download brief YAML</button
                    ><a
                        href="/schemas/v1/brief.schema.json"
                        download
                        class="underline"
                        >Brief schema</a
                    ><a
                        href="/agents/OPPM_AGENT_GUIDE.md"
                        download
                        class="underline"
                        >Agent Guide</a
                    >
                </div>
                <details class="mt-4">
                    <summary class="cursor-pointer font-semibold">
                        View brief YAML
                    </summary>
                    <pre
                        class="mt-2 rounded-lg bg-teal-50 p-3 text-xs break-all whitespace-pre-wrap"
                        >{{ yaml }}</pre
                    >
                </details>
            </section>
            <section
                :inert="busy"
                class="min-w-0 rounded-xl border border-teal-900/15 bg-white p-4"
            >
                <ResearchHandoff
                    v-if="assessment.research_guidance"
                    :brief="brief"
                    @attach="attachResearch"
                />
                <h2 class="mb-2 text-lg font-semibold">What we still need</h2>
                <p class="mb-3 text-xs text-slate-600">
                    Select any item to answer or revise it.
                </p>
                <button
                    v-for="(q, i) in questions"
                    type="button"
                    :key="q.key"
                    class="flex w-full items-start justify-between gap-3 border-t border-teal-900/10 px-2 py-3 text-left hover:bg-teal-50 aria-current:bg-teal-50"
                    :aria-current="i === index ? 'step' : undefined"
                    @click="go(i)"
                >
                    <span class="font-semibold">{{ q.label }}</span>
                    <span
                        class="max-w-[60%] text-right wrap-anywhere"
                        :class="
                            answers[q.key] ? 'text-teal-800' : 'text-slate-500'
                        "
                        >{{ answers[q.key] || 'Open' }}</span
                    >
                </button>
            </section>
            <ProvisionalPreview
                :has-work="hasWork"
                v-if="
                    brief.discovery &&
                    brief.outcome?.completion &&
                    months > 0 &&
                    months <= 36
                "
                :key="yaml"
                :brief="brief"
                :months="months"
            />
        </template>
    </div>
</template>
<style scoped>
button {
    cursor: pointer;
}
.primary {
    background: #006750;
    color: white;
    border-radius: 8px;
    padding: 11px 16px;
    font-weight: 600;
}
.primary:disabled {
    opacity: 0.5;
    cursor: default;
}
textarea,
input:not([type='radio']) {
    border: 1px solid #8aada3;
    border-radius: 8px;
    background: white;
    font-size: 16px;
    padding: 10px;
    width: 100%;
    min-width: 0;
}
</style>
