<script setup lang="ts">
import { computed, ref } from 'vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import TrendPlot from '@/components/TrendPlot.vue';
import type { ExecutionMapping } from '@/composables/executionGuide';
import { trendCharts } from '@/composables/executionTrends';
const props = defineProps<{
    history: WeeklyReview[];
    initial: number;
    dashboard: WeeklyReview['scoreboard'];
    mapping: ExecutionMapping | null;
}>();
const emit = defineEmits<{ open: [number] }>();
const selected = ref(Math.min(props.initial, props.history.length - 1));
const charts = computed(() =>
    trendCharts(props.history, props.dashboard, props.mapping),
);
</script>
<template>
    <div class="mt-3">
        <h3 class="font-bold">Execution Health · Trends</h3>
        <p v-if="!history.length" class="mt-3">
            Save a weekly review to start tracking progress.
        </p>
        <template v-else>
            <p class="mt-1 text-xs">
                Saved reviews using the current map. The sheet shows live
                values.
            </p>
            <div class="mt-3 flex items-center gap-2">
                <select
                    v-model="selected"
                    aria-label="Chart review"
                    class="min-w-0 flex-1 rounded-md border border-teal-800/40 bg-white p-2"
                >
                    <option v-for="(r, i) in history" :key="r.date" :value="i">
                        {{ r.date }} · {{ r.cutoff }}
                    </option>
                </select>
                <button
                    class="cursor-pointer underline"
                    @click="emit('open', selected)"
                >
                    Open snapshot
                </button>
            </div>
            <section
                v-for="(chart, j) in charts"
                :key="j"
                class="mt-3 rounded-xl border border-teal-900/15 bg-white p-3"
            >
                <div class="flex items-center justify-between gap-1">
                    <h4 class="font-semibold">{{ chart.title }}</h4>
                    <strong
                        aria-live="polite"
                        class="text-teal-800 tabular-nums"
                        >{{ chart.points[selected]?.detail ?? '—' }}</strong
                    >
                </div>
                <p v-if="chart.label" class="text-xs text-slate-600">
                    {{ chart.label }}
                </p>
                <p v-if="!chart.path" class="my-2 text-xs">{{ chart.empty }}</p>
                <div v-else class="mt-1">
                    <TrendPlot
                        :chart="chart"
                        :history="history"
                        :selected="selected"
                    />
                </div>
            </section>
            <p class="mt-3 text-xs leading-relaxed">
                Each step represents one review. WIG progress uses the target
                recorded that day. Reliability counts Done out of all results,
                including missed and carried commitments. Gaps mean no
                comparable data.
            </p>
        </template>
    </div>
</template>
