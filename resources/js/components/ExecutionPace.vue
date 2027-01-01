<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { pace } from '@/composables/executionPace';
import type { PaceInput } from '@/composables/executionPace';
const props = defineProps<{ rows: PaceInput[] }>();
const initial = () =>
    Math.max(
        0,
        props.rows.findIndex((r) => r.current < r.target),
    );
const index = ref(initial());
const item = computed(() => props.rows[index.value] ?? props.rows[0]);
const baseline = computed(() => pace(item.value));
const closed = computed(() => item.value.day >= item.value.deadline);
const unit = computed(() => (closed.value ? 'day' : item.value.unit));
const windowDays = ref<number | string>(item.value?.window ?? 7);
const trial = ref<number | string>('');
watch(item, () => {
    trial.value = '';
    windowDays.value = item.value?.window ?? 7;
});
const days = computed(() => Number(windowDays.value));
const valid = computed(
    () => Number.isInteger(days.value) && days.value > 0 && days.value <= 365,
);
const forecast = computed(() =>
    pace(item.value, closed.value && valid.value ? days.value : 0),
);
const rate = (value: number | null) =>
    value === null
        ? '—'
        : value > 0 && value < 0.005
          ? '<0.01'
          : value.toFixed(2);
const project = (n: number | null) =>
    n === null ? '—' : Math.round(n).toLocaleString('en-US');
const scenario = computed(() => {
    if (
        trial.value === '' ||
        !Number.isFinite(Number(trial.value)) ||
        Number(trial.value) < 0 ||
        Number(trial.value) > 1000000
    ) {
        return null;
    }

    return item.value.current + Number(trial.value) * forecast.value.time;
});
</script>
<template>
    <div
        role="region"
        aria-label="Pace and recovery"
        class="space-y-2 text-sm tabular-nums"
    >
        <template v-if="item">
            <select
                v-if="rows.length > 1"
                v-model.number="index"
                aria-label="Pace measure"
                class="w-full rounded-lg border border-teal-900/25 bg-white p-2 font-semibold"
            >
                <option v-for="(row, i) in rows" :key="i" :value="i">
                    {{ row.label }} · {{ row.current }} of {{ row.target }}
                </option>
            </select>
            <div class="rounded-xl bg-teal-950 p-3 text-white">
                <p class="text-xs font-semibold text-teal-100">
                    {{ item.label }} ·
                    {{ item.unit === 'day' ? 'Day' : 'Period' }}
                    {{ item.day }} of {{ item.deadline }}
                </p>
                <p class="mt-1 font-serif text-2xl">
                    <template v-if="!baseline.remaining"
                        >Target reached · {{ item.current }} of
                        {{ item.target }}</template
                    >
                    <template v-else-if="closed"
                        >Deadline reached ·
                        {{ baseline.remaining }} short</template
                    >
                    <template v-else
                        >{{ baseline.remaining }} more in {{ baseline.time }}
                        {{ unit }}{{ baseline.time === 1 ? '' : 's' }}</template
                    >
                </p>
                <div
                    class="mt-2 h-2 overflow-hidden rounded-full bg-white/20"
                    aria-hidden="true"
                >
                    <div
                        class="h-full bg-teal-300"
                        :style="{
                            width:
                                Math.min(
                                    100,
                                    (item.current / Math.max(1, item.target)) *
                                        100,
                                ) + '%',
                        }"
                    ></div>
                </div>
                <p class="mt-1 text-xs">
                    {{ item.current }} of {{ item.target }} ·
                    {{ closed ? 'Actual at cutoff' : 'Progress to target' }}
                </p>
            </div>
            <dl
                class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-teal-900/15 bg-teal-900/15 text-xs"
            >
                <div class="bg-white p-2">
                    <dt>Observed / {{ unit }}</dt>
                    <dd class="text-lg font-bold">{{ rate(item.observed) }}</dd>
                </div>
                <div class="bg-white p-2">
                    <dt>Required / {{ unit }}</dt>
                    <dd class="text-lg font-bold">
                        {{ closed ? 'No time left' : rate(baseline.needed) }}
                    </dd>
                </div>
                <div class="bg-white p-2">
                    <dt>{{ closed ? 'Actual finish' : 'Projected finish' }}</dt>
                    <dd class="text-lg font-bold">
                        {{ project(baseline.projected) }} / {{ item.target }}
                    </dd>
                </div>
                <div class="bg-white p-2">
                    <dt>
                        {{ closed ? 'Remaining gap' : 'Projected shortfall' }}
                    </dt>
                    <dd class="text-lg font-bold">
                        {{
                            baseline.projected === null
                                ? '—'
                                : project(
                                      Math.max(
                                          0,
                                          item.target - baseline.projected,
                                      ),
                                  )
                        }}
                    </dd>
                </div>
            </dl>
            <p class="text-xs">
                {{ item.basis }}
                <template v-if="!closed && baseline.duration"
                    >At this pace the target falls on {{ unit }}
                    {{ item.day + baseline.duration }}.</template
                >
            </p>
            <div
                v-if="baseline.remaining"
                class="space-y-2 rounded-lg border border-teal-900/15 bg-white p-3"
            >
                <strong>{{
                    closed ? 'Recovery scenario' : 'Recovery pace'
                }}</strong>
                <template v-if="closed">
                    <label class="flex items-center justify-between gap-1"
                        >Extra calendar days<input
                            v-model.number="windowDays"
                            type="number"
                            min="1"
                            max="365"
                            class="w-20 rounded border border-slate-400 p-1.5"
                    /></label>
                    <p v-if="!valid">Enter 1 to 365 whole days.</p>
                    <p v-else>
                        {{
                            item.next && days === item.window
                                ? 'By the ' + item.next + ' review'
                                : 'In this window'
                        }}
                        · {{ baseline.remaining }} more at
                        {{ rate(forecast.needed) }} per day.
                        <template v-if="forecast.duration !== null"
                            >At the observed pace, closing the gap takes
                            {{ forecast.duration }} calendar days.</template
                        >
                    </p>
                </template>
                <template v-else>
                    <p v-if="baseline.change !== null">
                        Increase the observed pace by
                        <strong class="text-amber-900"
                            >{{ Math.round(baseline.change) }}%</strong
                        >
                        to reach {{ item.target }} by {{ unit }}
                        {{ item.deadline }}.
                    </p>
                    <p v-else-if="baseline.needed !== null">
                        Average {{ rate(baseline.needed) }} per {{ unit }} to
                        reach the target.
                    </p>
                    <label class="flex items-center justify-between"
                        >Try a pace per {{ unit
                        }}<input
                            v-model.number="trial"
                            type="number"
                            min="0"
                            max="1000000"
                            step="any"
                            class="w-24 rounded border border-slate-400 p-1.5"
                            :placeholder="
                                String(Math.ceil(baseline.needed ?? 0))
                            "
                    /></label>
                    <p v-if="trial !== ''" role="status">
                        {{
                            scenario === null
                                ? 'Enter a pace from 0 to 1,000,000.'
                                : 'Scenario finish · ' +
                                  project(scenario) +
                                  ' of ' +
                                  item.target
                        }}
                    </p>
                </template>
                <p class="text-xs text-slate-600">
                    Assumes a steady pace. Scenarios leave the plan and deadline
                    unchanged.
                </p>
            </div>
        </template>
        <p v-else>Map a count measure or add tasks to review pace.</p>
    </div>
</template>
