<script setup lang="ts">
import { Columns2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
export type ComparisonRow = {
    label: string;
    unit: string;
    baseline: number | null;
    current: number | null;
    delta: number | null;
};
const props = defineProps<{
    sections: Record<string, ComparisonRow[]>;
    project: string;
    independent: boolean;
    disabled: boolean;
    urgent: string[];
}>();
const modal = ref<HTMLDialogElement>();
const changedOnly = ref(false);
const changed = (row: ComparisonRow) => row.delta !== 0;
const changes = computed(
    () => Object.values(props.sections).flat().filter(changed).length,
);
const groups = computed(() =>
    Object.entries(props.sections)
        .map(([name, rows]) => ({
            name,
            rows: changedOnly.value ? rows.filter(changed) : rows,
        }))
        .filter((group) => group.rows.length),
);
const format = new Intl.NumberFormat('en-US', { maximumFractionDigits: 1 });
function display(
    value: number | null,
    unit: ComparisonRow['unit'],
    delta = false,
) {
    if (value === null) {
        return '—';
    }

    const sign = delta && value !== 0 ? (value > 0 ? '+' : '−') : '';
    const suffix = unit === 'percent' ? (delta ? ' pp' : '%') : '';

    return (
        sign +
        (unit === 'usd'
            ? '$'
            : unit === 'percent' || unit === 'count'
              ? ''
              : unit.toUpperCase() + ' ') +
        format.format(Math.abs(value)) +
        suffix
    );
}
function open() {
    changedOnly.value = false;
    modal.value?.showModal();
}
</script>
<template>
    <div class="shrink-0">
        <button
            :disabled="disabled"
            class="flex items-center gap-1.5 font-medium text-teal-800 disabled:opacity-40"
            @click="open"
        >
            <Columns2 :size="15" />Compare baseline
        </button>
        <dialog
            ref="modal"
            aria-labelledby="compare-title"
            class="m-auto max-h-[92dvh] w-[660px] max-w-[96vw] rounded-xl bg-white text-sm text-slate-800 shadow-xl backdrop:bg-slate-950/30"
            @keydown.stop
        >
            <div
                class="sticky top-0 z-10 border-b border-slate-200 bg-white p-5 pb-4"
            >
                <div class="flex items-center justify-between">
                    <h2 id="compare-title" class="text-lg font-semibold">
                        Baseline comparison
                    </h2>
                    <button
                        class="rounded p-1 hover:bg-slate-100"
                        aria-label="Close comparison"
                        @click="modal?.close()"
                    >
                        <X :size="18" />
                    </button>
                </div>
                <p class="mt-1 text-xs text-slate-600">{{ project }}</p>
                <div
                    class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs"
                >
                    <span class="font-medium"
                        >{{ independent ? 'Imported plan' : 'Day 3 sample' }} →
                        Current session</span
                    >
                    <label
                        class="flex cursor-pointer items-center gap-2 font-medium text-teal-800"
                        ><input
                            type="checkbox"
                            v-model="changedOnly"
                            class="accent-teal-800"
                        />Changes only ({{ changes }})</label
                    >
                </div>
            </div>
            <div class="overflow-x-auto px-3 py-3 sm:px-5">
                <table
                    v-if="groups.length"
                    class="w-full text-right text-xs tabular-nums sm:text-[13px]"
                >
                    <thead class="text-xs text-slate-600">
                        <tr>
                            <th class="p-2 text-left">Indicator</th>
                            <th class="p-2">Baseline</th>
                            <th class="p-2">Current</th>
                            <th class="p-2">Change</th>
                        </tr>
                    </thead>
                    <tbody v-for="group in groups" :key="group.name">
                        <tr>
                            <th
                                colspan="4"
                                scope="rowgroup"
                                class="bg-slate-100 px-2 py-1.5 text-left text-xs font-semibold text-slate-600"
                            >
                                {{ group.name }}
                            </th>
                        </tr>
                        <tr
                            v-for="row in group.rows"
                            :key="row.label + row.unit"
                            class="border-b border-slate-100"
                        >
                            <th
                                scope="row"
                                class="px-2 py-1.5 text-left font-normal"
                            >
                                {{ row.label }}
                            </th>
                            <td class="px-2 py-1.5 text-slate-600">
                                {{ display(row.baseline, row.unit) }}
                            </td>
                            <td class="px-2 py-1.5 font-semibold">
                                {{ display(row.current, row.unit) }}
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap">
                                <span
                                    :class="
                                        changed(row)
                                            ? 'rounded bg-teal-50 px-1.5 py-0.5 font-semibold text-teal-900'
                                            : 'text-slate-400'
                                    "
                                    >{{
                                        row.baseline === null
                                            ? 'Added'
                                            : row.current === null
                                              ? 'Removed'
                                              : row.delta === 0
                                                ? '—'
                                                : display(
                                                      row.delta,
                                                      row.unit,
                                                      true,
                                                  )
                                    }}</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="py-6 text-center text-slate-600">
                    All indicators match the baseline.
                </p>
                <div
                    v-if="urgent.length"
                    class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-950"
                >
                    <strong>Immediate attention</strong>
                    <p v-for="risk in urgent" :key="risk">{{ risk }}</p>
                </div>
                <p class="mt-3 text-xs leading-5 text-slate-500">
                    Changes use the original plan, even after saving a local
                    draft. Percentage changes are in percentage points (pp).
                    <template v-if="!independent"
                        >Total received includes startup cash.</template
                    >
                </p>
            </div>
        </dialog>
    </div>
</template>
