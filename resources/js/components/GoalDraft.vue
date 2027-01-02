<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, computed, nextTick } from 'vue';
import ExampleSheet from '@/components/ExampleSheet.vue';
import { downloadBlob } from '@/composables/organizationProfiles';
import { briefYaml, housingGoal } from '@/composables/planningBrief';
import type { PlanningBrief, BriefDuration } from '@/composables/planningBrief';
import { wigSuggestion } from '@/composables/wigSuggestion';
import { draft } from '@/routes/planning';
import { importYaml } from '@/routes/studio';
const props = defineProps<{ brief: PlanningBrief; hasWork: boolean }>();
const emit = defineEmits<{ back: [] }>();
const seed = props.brief;
const housing = housingGoal(seed.goal);
const hint = wigSuggestion(seed.goal);
const span = seed.goal.match(
    /\b(?:in|within|over)\s+(\d+|a|one)\s+(day|week|month|year)s?\b/i,
);
const leader = ref(seed.project_leader ?? '');
const start = ref(seed.start_date ?? '');
const measure = ref(seed.outcome?.measure ?? hint?.measure ?? '');
const target = ref(seed.outcome?.target ?? hint?.target);
const baseline = ref(seed.outcome?.baseline);
const completion = ref(seed.outcome?.completion ?? '');
const length = ref(
    seed.duration?.value ??
        hint?.days ??
        (span ? Number(span[1]) || 1 : undefined),
);
const unit = ref<BriefDuration['unit']>(
    seed.duration?.unit ??
        (span?.[2].toLowerCase() as BriefDuration['unit']) ??
        'day',
);
const busy = ref(false);
const error = ref('');
type Preview = {
    elements: InstanceType<typeof ExampleSheet>['$props']['elements'];
    yaml: string;
    forecast: string;
    open: string[];
    tasks: string[];
    timeline: {
        periods: number;
        start_date: string;
        end_date: string;
        period_days: number;
    };
};
const result = ref<Preview>();
const review = ref<HTMLElement>();
const zoom = ref(false);
const interval = computed(
    () =>
        ({
            1: 'daily',
            3: 'three-day',
            7: 'weekly',
            14: 'fortnightly',
            31: 'monthly',
        })[result.value?.timeline.period_days ?? 1],
);
async function preview() {
    if (busy.value || !length.value) {
        return;
    }

    error.value = '';
    busy.value = true;

    try {
        const brief = {
            ...seed,
            project_leader: leader.value.trim(),
            start_date: start.value,
            duration: { value: length.value, unit: unit.value },
            outcome: {
                completion: completion.value.trim(),
                measure: measure.value.trim(),
                target: target.value,
                baseline: baseline.value,
            },
        };
        const res = await fetch(draft.url(), {
            method: 'POST',
            credentials: 'omit',
            headers: {
                'Content-Type': 'application/yaml',
                Accept: 'application/json',
            },
            body: briefYaml(brief),
            signal: AbortSignal.timeout(15000),
        });
        const data = await res.json();

        if (!res.ok) {
            error.value = data.message ?? 'Check your answers and try again.';

            return;
        }

        result.value = data;
        await nextTick();
        review.value?.focus();
        review.value?.scrollIntoView({ block: 'start' });
    } catch {
        error.value = 'Preview unavailable. Your answers are still here.';
    } finally {
        busy.value = false;
    }
}
function open() {
    if (
        !result.value ||
        busy.value ||
        (props.hasWork &&
            !window.confirm(
                'Replace the current Studio plan and clear undo history? Cancel to keep it.',
            ))
    ) {
        return;
    }

    busy.value = true;
    router.post(
        importYaml.url(),
        { yaml: result.value.yaml },
        {
            onError: (e) => (error.value = Object.values(e)[0]),
            onFinish: () => (busy.value = false),
        },
    );
}
function download() {
    if (result.value) {
        downloadBlob(
            new Blob([result.value.yaml], { type: 'application/yaml' }),
            'day-0.yaml',
        );
    }
}
</script>
<template>
    <section class="col-span-full min-w-0 space-y-4">
        <button
            type="button"
            class="underline"
            :disabled="busy"
            @click="emit('back')"
        >
            ← Return to brief
        </button>
        <h2 class="text-xl font-bold text-teal-950">{{ seed.goal }}</h2>
        <form
            v-if="!result"
            class="grid gap-4 rounded-xl border border-teal-900/20 bg-white p-4 sm:grid-cols-2"
            @submit.prevent="preview"
        >
            <p class="col-span-full">
                Confirm your starting point. Studio will suggest a schedule,
                tasks and a risk for review. Dates include weekends.
            </p>
            <label
                >Project leader<input v-model="leader" required maxlength="36"
            /></label>
            <label
                >Start date<input v-model="start" type="date" required
            /></label>
            <label
                >Duration<input
                    v-model.number="length"
                    required
                    type="number"
                    min="1"
                    max="9999"
                    :readonly="!!housing"
            /></label>
            <label
                >Time unit<select v-model="unit" :disabled="!!housing">
                    <option value="day">Days</option>
                    <option value="week">Weeks</option>
                    <option value="month">Months</option>
                    <option value="year">Years</option>
                </select></label
            >
            <label class="col-span-full"
                >What counts as complete?<input
                    v-model="completion"
                    required
                    maxlength="240"
            /></label>
            <label class="col-span-full"
                >Dashboard measure<input
                    v-model="measure"
                    required
                    maxlength="18"
                    :readonly="!!housing"
                    placeholder="e.g. Demos accepted"
            /></label>
            <label
                >Starting count<input
                    v-model.number="baseline"
                    type="number"
                    min="0"
                    :max="target ?? 999999999"
                    required
            /></label>
            <label
                >Target count<input
                    v-model.number="target"
                    type="number"
                    min="1"
                    max="999999999"
                    :readonly="!!housing"
                    required
            /></label>
            <p class="col-span-full text-xs">
                Preview sends your brief to Studio for validation. You decide
                whether to open the result.
            </p>
            <button class="primary" :disabled="busy">
                {{ busy ? 'Building…' : 'Preview Day 0 OPPM' }}
            </button>
        </form>
        <div
            v-else
            ref="review"
            tabindex="-1"
            class="grid min-w-0 scroll-mt-20 gap-4 outline-none lg:grid-cols-[1fr_320px]"
        >
            <div class="min-w-0">
                <div
                    class="mb-2 flex flex-wrap items-center justify-between gap-2"
                >
                    <b
                        >{{ result.timeline.periods }} {{ interval }} periods ·
                        {{ result.timeline.start_date }} –
                        {{ result.timeline.end_date }}</b
                    ><button class="underline" @click="zoom = !zoom">
                        {{ zoom ? 'Fit sheet' : 'Enlarge sheet' }}
                    </button>
                </div>
                <div class="overflow-auto rounded border border-teal-900/20">
                    <ExampleSheet
                        title="Day 0 draft"
                        :elements="result.elements"
                        :class="{ 'min-w-[1400px]': zoom }"
                    />
                </div>
            </div>
            <div class="space-y-3">
                <h3 class="text-lg font-bold">Day 0 · Proposed plan</h3>
                <p class="rounded-lg bg-amber-50 p-3 text-amber-950">
                    {{ result.forecast }}
                </p>
                <p v-if="result.open.length">
                    <b>Still open</b> · {{ result.open.join(', ') }}
                </p>
                <ol class="list-decimal space-y-1 pl-5">
                    <li v-for="task in result.tasks" :key="task">{{ task }}</li>
                </ol>
                <p>
                    Review the proposed dates and assignments before starting
                    work.
                </p>
                <div class="flex flex-wrap gap-3">
                    <button class="primary" :disabled="busy" @click="open">
                        Open in Studio</button
                    ><button class="underline" @click="download">
                        Download plan YAML</button
                    ><button
                        class="underline"
                        :disabled="busy"
                        @click="result = undefined"
                    >
                        Revise inputs
                    </button>
                </div>
            </div>
        </div>
        <p v-if="error" role="alert" class="text-red-800">{{ error }}</p>
    </section>
</template>
<style scoped>
input,
select {
    display: block;
    width: 100%;
    min-width: 0;
    margin-top: 4px;
    padding: 9px;
    border: 1px solid #8aada3;
    border-radius: 8px;
    font-size: 16px;
}
input:read-only,
select:disabled {
    background: #edf6f1;
}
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
</style>
