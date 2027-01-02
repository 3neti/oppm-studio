<script setup lang="ts">
import { computed, ref } from 'vue';
import type { GridData } from '@/composables/useGridInspection';
const props = defineProps<{
    rows: GridData['rows'];
    dates: string[];
    day: number;
    days: number;
    busy: boolean;
    message: string;
}>();
const emit = defineEmits<{ toggle: [row: number, period: number] }>();
const dialog = ref<HTMLDialogElement>();
const period = ref(1);
const assigned = computed(() =>
    props.rows
        .map((task, row) => ({ task, row }))
        .filter(
            ({ task }) =>
                task.start_month <= period.value &&
                task.end_month >= period.value,
        ),
);
function label(n: number) {
    return props.dates[n - 1] || 'Period ' + n;
}
function open() {
    period.value = Math.max(1, Math.min(props.days, props.day));
    dialog.value?.showModal();
}
</script>
<template>
    <div>
        <button type="button" :disabled="busy" @click="open">Calendar</button>
        <dialog
            ref="dialog"
            aria-label="Task calendar"
            class="m-auto max-h-[90dvh] w-[min(94vw,42rem)] overflow-y-auto rounded-xl bg-white p-5 text-left text-sm text-teal-950 shadow-xl backdrop:bg-black/40"
        >
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold">Task calendar</h2>
                <button type="button" @click="dialog?.close()">Close</button>
            </div>
            <p class="my-2">
                Check work completed in the selected period. Other periods stay
                unchanged.
            </p>
            <div class="grid grid-cols-3 gap-1 sm:grid-cols-6">
                <button
                    v-for="n in days"
                    :key="n"
                    type="button"
                    :aria-pressed="period === n"
                    :disabled="busy"
                    class="rounded border p-2 text-xs aria-pressed:bg-teal-900 aria-pressed:text-white"
                    @click="period = n"
                >
                    {{ label(n) }}
                </button>
            </div>
            <h3 class="my-3 font-semibold" aria-live="polite">
                {{ label(period) }} ·
                {{
                    assigned.filter(({ task }) =>
                        task.completed_months.includes(period),
                    ).length
                }}
                of {{ assigned.length }} complete
            </h3>
            <p v-if="!assigned.length">No tasks scheduled.</p>
            <button
                v-for="{ task, row } in assigned"
                :key="row"
                type="button"
                role="checkbox"
                :aria-checked="task.completed_months.includes(period)"
                :disabled="busy || task.on_hold"
                class="flex w-full items-center gap-3 border-t py-3 text-left aria-checked:bg-teal-50"
                @click="emit('toggle', row, period)"
            >
                <span
                    aria-hidden="true"
                    class="inline-grid size-5 shrink-0 place-items-center rounded border"
                    >{{
                        task.completed_months.includes(period) ? '✓' : ''
                    }}</span
                >
                <span
                    >{{ row + 1 }}. {{ task.title }}
                    {{ task.on_hold ? '(on hold)' : '' }}</span
                >
                <span class="ml-auto text-xs"
                    >{{ task.completed_months.length }}/{{
                        task.end_month - task.start_month + 1
                    }}</span
                >
            </button>
            <p role="status">{{ busy ? 'Saving…' : message }}</p>
        </dialog>
    </div>
</template>
