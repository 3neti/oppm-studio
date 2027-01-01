<script setup lang="ts">
import type { TrendChart } from '@/composables/executionTrends';
const props = defineProps<{
    chart: TrendChart;
    history: { date: string }[];
    selected: number;
}>();
const tick = (i: number) => props.history[i].date.slice(5).replace('-', '/');
</script>
<template>
    <svg
        viewBox="0 0 320 108"
        style="display: block; width: 100%; height: 100%; min-height: 0"
        :style="{
            color: ['#08786b', '#305d9b', '#985515'][
                chart.percent ? (chart.outcome ? 0 : 2) : 1
            ],
        }"
        role="img"
        :aria-label="
            chart.title +
            ' · ' +
            chart.points
                .map(
                    (point, i) =>
                        history[i].date + ' ' + (point?.detail ?? '—'),
                )
                .join(', ')
        "
    >
        <path
            d="M14 18H306 M14 50.5H306 M14 83H306"
            stroke="#dce7e6"
            stroke-dasharray="3 3"
        />
        <path
            :d="chart.path"
            fill="none"
            stroke="currentColor"
            stroke-width="2.5"
            stroke-linejoin="round"
        />
        <g v-for="(point, i) in chart.coords" :key="i">
            <template v-if="point">
                <circle
                    :cx="point.x"
                    :cy="point.y"
                    :r="i === selected ? 5 : 3.5"
                    stroke="currentColor"
                    stroke-width="2"
                    :fill="i === selected ? 'currentColor' : 'white'"
                />
                <text
                    v-if="history.length <= 6 || i === selected"
                    :x="point.x"
                    :y="point.y - 8"
                    :text-anchor="
                        history.length === 1
                            ? 'middle'
                            : i === 0
                              ? 'start'
                              : i === history.length - 1
                                ? 'end'
                                : 'middle'
                    "
                    font-size="11"
                    font-weight="bold"
                    fill="currentColor"
                >
                    {{ point.label }}
                </text>
            </template>
            <text
                v-if="
                    history.length <= 6 || i === 0 || i === history.length - 1
                "
                :x="
                    history.length === 1
                        ? 160
                        : 14 + (i * 292) / (history.length - 1)
                "
                y="103"
                text-anchor="middle"
                font-size="10"
                fill="#415b57"
            >
                {{ tick(i) }}
            </text>
        </g>
    </svg>
</template>
