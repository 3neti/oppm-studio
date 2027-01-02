<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { downloadBlob } from '@/composables/organizationProfiles';
import {
    briefYaml,
    housingQuestions,
    prepareBrief,
    spanLabel,
} from '@/composables/planningBrief';
import type { BriefAnswers, PlanningBrief } from '@/composables/planningBrief';
const props = defineProps<{ seed: PlanningBrief }>();
const answers = ref<BriefAnswers>({});
const questions = computed(() => housingQuestions(answers.value));
const index = ref(0);
const current = computed(() => questions.value[index.value]);
const field = ref('');
const heading = ref<HTMLElement>();
const brief = computed(() => prepareBrief(props.seed, answers.value));
const yaml = computed(() => briefYaml(brief.value));
const missing = computed(() =>
    questions.value.filter((q) => !answers.value[q.key]),
);
const remaining = computed(() => {
    const row = brief.value.outcome;

    if (row?.baseline === undefined || !row.target) {
        return null;
    }

    return Math.max(0, row.target - row.baseline);
});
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
        if (q.key === 'completion' && answers.value.completion !== answer) {
            delete answers.value.baseline;
        }

        if (q.key === 'approvals' && answer === 'ready') {
            delete answers.value.approval_plan;
        }

        answers.value[q.key] = answer;
    }

    go(index.value + 1);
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
        <section>
            <p
                class="mb-2 text-xs font-bold tracking-widest text-teal-700 uppercase"
            >
                Planning brief · {{ missing.length }} open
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
                        />{{ option.charAt(0).toUpperCase() + option.slice(1) }}
                    </label>
                </fieldset>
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
                            answers[current.key] ? 'Keep answer' : 'Leave open'
                        }}
                    </button>
                    <button v-if="index" type="button" @click="go(index - 1)">
                        Back
                    </button>
                </div>
            </form>
            <p v-else class="mt-3">
                Review your answers below. Share the brief with your AI
                assistant and the Agent Guide to prepare a proposed plan.
                Confirm the schedule and owners before importing a full OPPM.
            </p>
            <div class="mt-6 rounded-xl bg-teal-950 p-4 text-white">
                <p class="text-xs tracking-wider text-teal-100 uppercase">
                    From your goal
                </p>
                <p class="mt-1 text-xl font-semibold">
                    {{ seed.outcome?.target }} {{ seed.outcome?.measure }} ·
                    {{ seed.duration && spanLabel(seed.duration) }}
                </p>
                <p v-if="remaining !== null" class="mt-2">
                    {{ remaining }} remaining<span
                        v-if="seed.duration?.unit === 'month' && remaining"
                    >
                        ·
                        {{
                            (remaining / seed.duration.value).toLocaleString(
                                'en-US',
                                { maximumFractionDigits: 2 },
                            )
                        }}
                        per month on average</span
                    >
                </p>
                <p
                    v-if="answers.approvals && answers.approvals !== 'ready'"
                    class="mt-2 text-amber-200"
                >
                    Approvals remain a dependency. Verify timing before
                    committing.
                </p>
            </div>
            <p class="mt-4 text-xs">
                Kept in this tab. Continue to record an answer. Download before
                leaving. A brief is input for planning and cannot be imported as
                a finished OPPM.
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
            class="min-w-0 rounded-xl border border-teal-900/15 bg-white p-4"
        >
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
                    :class="answers[q.key] ? 'text-teal-800' : 'text-slate-500'"
                    >{{ answers[q.key] || 'Open' }}</span
                >
            </button>
        </section>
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
