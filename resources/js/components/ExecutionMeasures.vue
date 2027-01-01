<script setup lang="ts">
import { computed, ref } from 'vue';
import type { ScoreRow } from '@/composables/executionScoreboard';
const props = defineProps<{
    rows: ScoreRow[];
    source: string;
    cutoff: string;
}>();
const selection = ref('');
const selected = computed(
    () =>
        props.rows.find((row) => row.label === selection.value) ??
        props.rows.find(
            (row) =>
                (row.role === 'Lead' && row.unit === 'Count') ||
                (row.role === 'Lead' && row.unit.startsWith('Percent')),
        ) ??
        props.rows[0],
);
const pair = computed(() =>
    selected.value?.inverse ? [selected.value, selected.value.inverse] : [],
);
</script>
<template>
    <section aria-label="Measure definitions" class="space-y-3 text-sm">
        <template v-if="selected">
            <label class="block text-xs font-semibold"
                >Measure · {{ cutoff }}
                <select
                    class="mt-1 w-full rounded-lg border border-teal-900/25 bg-white p-2 text-sm"
                    :value="selected.label"
                    @change="
                        selection = ($event.target as HTMLSelectElement).value
                    "
                >
                    <option
                        v-for="row in rows"
                        :key="row.label"
                        :value="row.label"
                    >
                        {{ row.label }} · {{ row.role }}
                    </option>
                </select></label
            >
            <p class="text-xs font-semibold text-teal-800">
                {{ selected.unit }}
            </p>
            <div class="space-y-3" aria-live="polite">
                <article
                    v-for="row in pair"
                    :key="row.direction"
                    class="rounded-xl border border-teal-900/15 bg-white p-3"
                >
                    <div
                        class="flex items-center justify-between gap-2 text-xs font-bold"
                    >
                        <span class="text-teal-800">{{
                            row.direction === 'higher'
                                ? '↑ Higher is better'
                                : '↓ Lower is better'
                        }}</span>
                        <span
                            class="rounded px-2 py-1"
                            :class="
                                row.gap === null
                                    ? 'bg-slate-100'
                                    : row.verdict === 'Behind'
                                      ? 'bg-amber-100 text-amber-950'
                                      : 'bg-emerald-100 text-emerald-950'
                            "
                            >{{ row.verdict }}</span
                        >
                    </div>
                    <h4 class="my-1 font-serif text-xl">{{ row.label }}</h4>
                    <p class="text-xs text-slate-700">{{ row.definition }}</p>
                    <dl
                        class="mt-3 flex flex-wrap justify-between gap-1 border-t border-slate-200 pt-2 text-xs tabular-nums"
                    >
                        <div
                            v-for="key in [
                                'actual',
                                'expected',
                                'variance',
                                'target',
                            ] as const"
                            :key="key"
                        >
                            <dt class="capitalize">
                                {{ key === 'target' ? 'Final' : key }}
                            </dt>
                            <dd class="font-bold">{{ row[key] }}</dd>
                        </div>
                    </dl>
                </article>
            </div>
            <p class="text-xs leading-relaxed text-slate-700">
                Variance = actual − expected. {{ source }}
            </p>
        </template>
        <p v-else>No measures available.</p>
    </section>
</template>
