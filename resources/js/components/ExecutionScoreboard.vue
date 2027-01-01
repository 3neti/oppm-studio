<script setup lang="ts">
import type { ScoreRow } from '@/composables/executionScoreboard';
defineProps<{ rows: ScoreRow[]; cutoff: string; source: string }>();
</script>
<template>
    <div
        class="my-3 overflow-hidden rounded-xl border border-teal-900/15 bg-white"
    >
        <div class="bg-teal-950 px-3 py-2 text-xs font-semibold text-white">
            Scoreboard · {{ cutoff }}
        </div>
        <div class="overflow-x-auto">
            <table
                class="w-full text-right text-xs tabular-nums"
                aria-label="Execution scoreboard"
            >
                <thead class="bg-teal-50 text-teal-950">
                    <tr>
                        <th class="text-left">Measure</th>
                        <th>Actual</th>
                        <th>Expected</th>
                        <th>Variance</th>
                        <th>Final</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(row, i) in rows"
                        :key="i"
                        class="border-t border-slate-100"
                    >
                        <th scope="row" class="text-left">
                            <span
                                class="block text-[10px] font-semibold tracking-wide text-teal-700 uppercase"
                                >{{ row.role }}</span
                            >{{ row.label }}
                        </th>
                        <td class="font-bold">{{ row.actual }}</td>
                        <td>{{ row.expected }}</td>
                        <td>
                            <span
                                class="rounded px-1 py-1 font-bold whitespace-nowrap"
                                :class="
                                    row.gap === null
                                        ? 'text-slate-500'
                                        : row.gap === 0
                                          ? 'bg-emerald-100 text-emerald-900'
                                          : row.gap < 0
                                            ? 'bg-amber-100 text-amber-950'
                                            : 'bg-sky-100 text-sky-900'
                                "
                                >{{ row.variance }}</span
                            >
                        </td>
                        <td>{{ row.target }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            class="border-t border-slate-200 px-3 py-2 text-xs leading-relaxed text-slate-700"
        >
            Variance = actual − expected. {{ source }}
        </p>
    </div>
</template>
<style scoped>
th,
td {
    padding: 8px 4px;
}
th:first-child {
    padding-left: 10px;
    overflow-wrap: anywhere;
    min-width: 84px;
}
td:last-child,
th:last-child {
    padding-right: 10px;
}
</style>
