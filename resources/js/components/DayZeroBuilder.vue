<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { computed, ref, shallowRef, watch } from 'vue';
import { openingSheet } from '@/composables/dayZero';
import { createPlan, previewPlan } from '@/routes/studio';
type Elements = Parameters<typeof openingSheet>[0];
const props = defineProps<{ focus: boolean; hasWork: boolean }>();
const step = defineModel<number>({ required: true });
const chapters = [
    'Goal',
    'Score',
    'Objectives',
    'Tasks',
    'Schedule',
    'People',
    'Risks',
    'Forecast',
    'Review',
];
const project = ref(''),
    leader = ref(''),
    goal = ref(''),
    days = ref(30),
    measure = ref(''),
    target = ref<number>(),
    forecast = ref('');
const objectives = ref<{ label: string; target: string }[]>([]);
const task = () => ({ title: '', start: 1, end: 1, result: 0, owner: 0 });
const tasks = ref([task()]);
const people = ref<string[]>([]);
const risks = ref<
    {
        title: string;
        response: string;
        day: number;
        owner: number;
        result: number;
    }[]
>([]);
const names = computed(() => [leader.value || 'Project lead', ...people.value]);
const results = computed(() =>
    objectives.value.length
        ? objectives.value.map((o, i) => o.label || 'Objective ' + (i + 1))
        : [measure.value || 'Main goal'],
);
function assign(owner: number) {
    return owner ? { PL: 'A', ['P' + owner]: 'R' } : { PL: 'A/R' };
}
function remove(index: number, kind: 'owner' | 'result') {
    const rows = kind === 'owner' ? people.value : objectives.value;
    rows.splice(index, 1);
    const removed = index + Number(kind === 'owner');

    for (const row of [...tasks.value, ...risks.value]) {
        if (row[kind] === removed) {
            row[kind] = 0;
        } else if (row[kind] > removed) {
            row[kind]--;
        }
    }
}
const payload = computed(() => ({
    project: project.value.trim() || '—',
    leader: leader.value.trim() || '—',
    objective: goal.value.trim() || '—',
    days: days.value,
    metric: measure.value.trim() || '—',
    target: target.value || 1,
    ...(objectives.value.length
        ? {
              objectives: objectives.value.map((o) => ({
                  label: o.label.trim() || '—',
                  target: o.target.trim() || '—',
              })),
          }
        : {}),
    roles: names.value.map((name, i) => ({
        code: i ? 'P' + i : 'PL',
        name: name.trim() || '—',
    })),
    tasks: tasks.value.map((t) => ({
        title: t.title.trim() || '—',
        start: t.start,
        end: t.end,
        key_results: ['G' + (t.result + 1)],
        raci: assign(t.owner),
    })),
    risks: risks.value.map((r, i) => ({
        id: String.fromCharCode(65 + i),
        title: r.title.trim() || '—',
        target_or_threshold: r.response.trim() || '—',
        review_day: r.day,
        status: 'pending',
        objective_impact: { ['G' + (r.result + 1)]: 'direct' },
        raci: assign(r.owner),
    })),
    forecast: {
        summary: forecast.value.trim()
            ? { Forecast: forecast.value.trim() }
            : {},
        manual: {},
    },
}));
const missing = computed(() => [
    !project.value.trim() ||
        !leader.value.trim() ||
        !goal.value.trim() ||
        !(days.value >= 1 && days.value <= 36),
    !measure.value.trim() || !target.value || target.value < 1,
    objectives.value.some((o) => !o.label.trim() || !o.target.trim()),
    tasks.value.some((t) => !t.title.trim()),
    tasks.value.some(
        (t) => !(t.start >= 1 && t.end >= t.start && t.end <= days.value),
    ),
    people.value.some((p) => !p.trim()),
    risks.value.some(
        (r) =>
            !r.title.trim() ||
            !r.response.trim() ||
            !(r.day >= 1 && r.day <= days.value),
    ),
    false,
]);
const sheet = shallowRef<Elements>([]);
const pending = ref(true),
    saving = ref(false),
    error = ref(''),
    retry = ref(0);
const preview = useHttp<typeof payload.value, { elements: Elements }>(
    payload.value,
);
watch(
    [payload, retry],
    ([data], _, cleanup) => {
        let active = true;
        pending.value = true;
        error.value = '';
        const timer = window.setTimeout(async () => {
            try {
                preview.transform(() => data);
                const response = await preview.post(previewPlan.url());

                if (active) {
                    sheet.value = openingSheet(response.elements);
                }
            } catch {
                if (active) {
                    error.value =
                        Object.values(preview.errors)[0] ||
                        'Preview unavailable. Check your connection and try again.';
                }
            } finally {
                if (active) {
                    pending.value = false;
                }
            }
        }, 350);
        cleanup(() => {
            active = false;
            clearTimeout(timer);
            preview.cancel();
        });
    },
    { immediate: true },
);
const ready = computed(
    () =>
        !pending.value &&
        !error.value &&
        !missing.value.some(Boolean) &&
        sheet.value.length > 0,
);
function create() {
    if (!ready.value || saving.value) {
        return;
    }

    if (
        props.hasWork &&
        !window.confirm(
            'Replace the active Studio plan and clear its undo history? Cancel to keep editing here.',
        )
    ) {
        return;
    }

    saving.value = true;
    router.post(createPlan.url(), payload.value, {
        onError: (errors) => {
            error.value = Object.values(errors)[0];
        },
        onFinish: () => {
            saving.value = false;
        },
    });
}
function printPlan() {
    if (ready.value) {
        window.print();
    }
}
const view = computed(() =>
    props.focus
        ? [
              '',
              '90 40 631 90',
              '341 437 380 135',
              '31 353 264 219',
              '31 82 347 234',
              '94 79 533 379',
              '595 80 126 390',
              '31 299 690 143',
              '88 481 633 91',
          ][step.value] || '31 41 690 531'
        : '31 41 690 531',
);
</script>
<template>
    <div class="builder">
        <nav aria-label="Plan sections">
            <button
                v-for="(chapter, i) in chapters"
                :key="chapter"
                :aria-current="step === i + 1 ? 'step' : undefined"
                @click="step = i + 1"
            >
                {{ i + 1 }} {{ chapter }}
            </button>
        </nav>
        <div class="workspace">
            <section class="sheet">
                <svg
                    :viewBox="view"
                    role="img"
                    aria-label="Your Day 0 plan"
                    style="
                        white-space: pre;
                        font-kerning: none;
                        text-rendering: geometricPrecision;
                    "
                >
                    <component
                        v-for="(item, index) in sheet"
                        :key="index"
                        :is="item.tag"
                        v-bind="item.attrs"
                    >
                        {{ item.text }}
                    </component>
                </svg>
                <p role="status">
                    {{
                        pending
                            ? 'Updating preview…'
                            : error
                              ? 'Preview needs attention'
                              : ready
                                ? 'Day 0 · Ready to print'
                                : 'Draft · Missing fields use preview defaults'
                    }}
                </p>
            </section>
            <aside :key="step">
                <h2>{{ chapters[step - 1] }}</h2>
                <template v-if="step === 1">
                    <label
                        >Wildly important goal<textarea
                            v-model="goal"
                            maxlength="180"
                            placeholder="From what, to what, by when?"
                        />
                    </label>
                    <label
                        >Project name<input v-model="project" maxlength="64"
                    /></label>
                    <label
                        >Project leader<input v-model="leader" maxlength="24"
                    /></label>
                    <label
                        >Duration in days<input
                            v-model.number="days"
                            type="number"
                            min="1"
                            max="36"
                    /></label>
                </template>
                <template v-else-if="step === 2">
                    <p>Choose one result to track from zero.</p>
                    <label
                        >Measure<input
                            v-model="measure"
                            maxlength="18"
                            placeholder="Trees planted"
                    /></label>
                    <label
                        >Target<input
                            v-model.number="target"
                            type="number"
                            min="1"
                            max="999999999"
                    /></label>
                </template>
                <template v-else-if="step === 3">
                    <p>
                        Your measure doubles as the objective unless you add
                        supporting objectives.
                    </p>
                    <fieldset v-for="(o, i) in objectives" :key="i">
                        <label
                            >Objective {{ i + 1
                            }}<input v-model="o.label" maxlength="24"
                        /></label>
                        <label
                            >Success criterion<input
                                v-model="o.target"
                                maxlength="48"
                        /></label>
                        <button @click="remove(i, 'result')">
                            Remove objective
                        </button>
                    </fieldset>
                    <button
                        :disabled="objectives.length >= 6"
                        @click="objectives.push({ label: '', target: '' })"
                    >
                        + Add objective
                    </button>
                </template>
                <template v-else-if="step === 4">
                    <fieldset v-for="(t, i) in tasks" :key="i">
                        <label
                            >Task {{ i + 1
                            }}<input v-model="t.title" maxlength="100"
                        /></label>
                        <label v-if="results.length > 1"
                            >Supports<select v-model="t.result">
                                <option
                                    v-for="(name, j) in results"
                                    :key="j"
                                    :value="j"
                                >
                                    {{ name }}
                                </option>
                            </select></label
                        >
                        <button
                            v-if="tasks.length > 1"
                            @click="tasks.splice(i, 1)"
                        >
                            Remove task
                        </button>
                    </fieldset>
                    <button
                        :disabled="tasks.length >= 22"
                        @click="tasks.push(task())"
                    >
                        + Add task
                    </button>
                </template>
                <template v-else-if="step === 5">
                    <p>
                        Schedule work between Day 1 and Day {{ days }}. All
                        squares stay open.
                    </p>
                    <fieldset v-for="(t, i) in tasks" :key="i">
                        <strong>{{ t.title || 'Task ' + (i + 1) }}</strong>
                        <div class="grid grid-cols-2 gap-2">
                            <label
                                >Start day<input
                                    v-model.number="t.start"
                                    type="number"
                                    min="1"
                                    :max="days"
                            /></label>
                            <label
                                >End day<input
                                    v-model.number="t.end"
                                    type="number"
                                    :min="t.start"
                                    :max="days"
                            /></label>
                        </div>
                    </fieldset>
                </template>
                <template v-else-if="step === 6">
                    <p>
                        The leader stays accountable. Choose who does each task.
                    </p>
                    <fieldset v-for="(_, i) in people" :key="i">
                        <label
                            >Team member {{ i + 1
                            }}<input v-model="people[i]" maxlength="24"
                        /></label>
                        <button @click="remove(i, 'owner')">
                            Remove person
                        </button>
                    </fieldset>
                    <button
                        :disabled="people.length >= 7"
                        @click="people.push('')"
                    >
                        + Add person
                    </button>
                    <label v-for="(t, i) in tasks" :key="i"
                        >{{ t.title || 'Task ' + (i + 1)
                        }}<select v-model="t.owner">
                            <option
                                v-for="(name, j) in names"
                                :key="j"
                                :value="j"
                            >
                                {{ name }}
                            </option>
                        </select></label
                    >
                </template>
                <template v-else-if="step === 7">
                    <p>
                        What could stop the team? Add a risk and a response, or
                        continue.
                    </p>
                    <fieldset v-for="(r, i) in risks" :key="i">
                        <label
                            >Risk {{ i + 1
                            }}<input v-model="r.title" maxlength="65"
                        /></label>
                        <label
                            >Response<input
                                v-model="r.response"
                                maxlength="110"
                        /></label>
                        <label
                            >Review day<input
                                v-model.number="r.day"
                                type="number"
                                min="1"
                                :max="days"
                        /></label>
                        <label
                            >Responsible<select v-model="r.owner">
                                <option
                                    v-for="(name, j) in names"
                                    :key="j"
                                    :value="j"
                                >
                                    {{ name }}
                                </option>
                            </select></label
                        >
                        <label
                            >Affected objective<select v-model="r.result">
                                <option
                                    v-for="(name, j) in results"
                                    :key="j"
                                    :value="j"
                                >
                                    {{ name }}
                                </option>
                            </select></label
                        >
                        <button @click="risks.splice(i, 1)">Remove risk</button>
                    </fieldset>
                    <button
                        :disabled="risks.length >= 6"
                        @click="
                            risks.push({
                                title: '',
                                response: '',
                                day: 1,
                                owner: 0,
                                result: 0,
                            })
                        "
                    >
                        + Add risk
                    </button>
                </template>
                <label v-else-if="step === 8"
                    >Opening forecast<textarea
                        v-model="forecast"
                        maxlength="160"
                        placeholder="What will you check at the first review?"
                    />
                </label>
                <template v-else>
                    <p v-if="missing.some(Boolean)">
                        Complete these sections before printing.
                    </p>
                    <template v-for="(incomplete, i) in missing" :key="i"
                        ><button v-if="incomplete" @click="step = i + 1">
                            Finish {{ chapters[i] }} →
                        </button></template
                    >
                    <p v-if="ready">
                        Your plan starts with zero completed tasks. Print a copy
                        now or begin updating the plan in Studio.
                    </p>
                    <button
                        :disabled="!ready"
                        class="primary"
                        @click="printPlan"
                    >
                        Print Day 0
                    </button>
                    <button :disabled="!ready || saving" @click="create">
                        Start Day 1 in Studio
                    </button>
                </template>
                <p v-if="error" role="alert">
                    {{ error }} <button @click="retry++">Retry</button>
                </p>
            </aside>
        </div>
        <footer>
            <button :disabled="step === 1" @click="step--">Back</button
            ><span
                >Previewed on the server. Keep this page open until you print or
                start.</span
            ><button v-if="step < 9" class="primary" @click="step++">
                Next
            </button>
        </footer>
    </div>
</template>
<style scoped>
.builder {
    font-size: 14px;
}
nav,
footer {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 8px 14px;
    flex-wrap: wrap;
}
footer {
    justify-content: space-between;
    font-size: 12px;
}
button {
    cursor: pointer;
    padding: 8px 12px;
    border-radius: 8px;
    font-weight: 600;
    background: #e3f2eb;
}
button:hover,
button[aria-current],
.primary {
    background: #006750;
    color: white;
}
button:disabled {
    opacity: 0.45;
    cursor: default;
}
.workspace {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 340px;
}
.sheet {
    display: grid;
    place-items: center;
    align-content: center;
    background: #dce8e3;
    padding: 14px;
    gap: 8px;
}
svg {
    background: white;
    width: 100%;
    height: min(62dvh, 720px);
    box-shadow: 0 3px 15px #103e361a;
}
aside {
    padding: 20px;
    max-height: 69dvh;
    overflow: auto;
    display: flex;
    flex-direction: column;
    gap: 14px;
    overflow-wrap: anywhere;
}
aside > * {
    flex-shrink: 0;
}
h2 {
    font:
        26px Georgia,
        serif;
}
label {
    display: block;
    font-weight: 600;
}
input,
select,
textarea {
    background: white;
    border: 1px solid #8aada3;
    border-radius: 6px;
    display: block;
    width: 100%;
    padding: 7px;
    margin-top: 4px;
    font-weight: 400;
}
textarea {
    min-height: 90px;
}
fieldset {
    border-bottom: 1px solid #cfdfd9;
    padding-bottom: 12px;
    display: grid;
    gap: 8px;
    min-width: 0;
}
[role='alert'] {
    color: #983708;
}
@media (max-width: 820px) {
    .workspace {
        display: block;
    }
    svg {
        height: 32dvh;
    }
    aside {
        max-height: none;
    }
    footer span {
        width: 100%;
        order: 3;
    }
}
@media print {
    nav,
    aside,
    footer,
    .sheet p {
        display: none;
    }
    .workspace,
    .sheet {
        display: block;
        background: white;
        padding: 0;
    }
    svg {
        width: 240mm;
        height: auto;
        margin: auto;
        box-shadow: none;
    }
}
</style>
