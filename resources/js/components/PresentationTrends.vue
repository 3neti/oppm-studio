<script setup lang="ts">
import TrendPlot from '@/components/TrendPlot.vue';
import type { PresentationHistory } from '@/composables/executionTrends';

defineProps<{ history: PresentationHistory; step: number }>();
</script>
<template>
    <section
        data-board-trends
        aria-label="Historical execution health"
        style="
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            gap: 10px;
            justify-content: safe center;
            flex: 0 0 30%;
            min-width: 0;
            min-height: 0;
            background: #e1efea;
            color: #103d37;
            padding: clamp(8px, 1vw, 18px);
            font:
                clamp(12px, 1vw, 17px)/1.3 system-ui,
                sans-serif;
            overflow: auto;
        "
    >
        <header>
            <strong style="font-size: 1.25em">Execution Health</strong>
            <div style="margin-top: 3px">
                {{ history.dates.length }} reviews ·
                {{ history.dates[0].date }} – {{ history.dates.at(-1)?.date }}
            </div>
        </header>
        <div
            v-for="chart in history.charts"
            :key="chart.title + chart.label"
            :style="{
                borderColor: step === chart.step ? '#08786b' : '#ccdfd9',
            }"
            style="
                display: flex;
                flex-direction: column;
                flex: 0 1 auto;
                min-height: 118px;
                box-sizing: border-box;
                background: white;
                border-width: 2px;
                border-style: solid;
                border-radius: 12px;
                padding: 10px;
            "
        >
            <strong style="font-size: 1.06em">{{ chart.title }}</strong>
            <div
                style="
                    display: flex;
                    justify-content: space-between;
                    gap: 4px;
                    flex-wrap: wrap;
                    margin: 4px 0 8px;
                    align-items: center;
                "
            >
                <span>{{ chart.label || 'Done / reviewed' }}</span>
                <strong style="font-size: 1.18em">{{
                    chart.points.at(-1)?.detail ?? '—'
                }}</strong>
            </div>
            <div style="min-height: 0; aspect-ratio: 320/108; width: 100%">
                <TrendPlot
                    :chart="chart"
                    :history="history.dates"
                    :selected="history.dates.length - 1"
                />
            </div>
        </div>
        <small>Latest saved values · One point per review</small>
    </section>
</template>
