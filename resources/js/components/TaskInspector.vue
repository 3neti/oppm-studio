<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { watch, computed, onMounted, onUnmounted, ref } from 'vue';
import RoleAssignments from '@/components/RoleAssignments.vue';
import { scheduleImpact } from '@/composables/scheduleImpact';
import type { GridData } from '@/composables/useGridInspection';
import { updateTask, addTask, removeTask } from '@/routes/studio';

const props = defineProps<
    GridData & { index: number; creating: boolean; reportDay: number }
>();
const emit = defineEmits<{ close: [] }>();
const confirming = ref(false);
const task: GridData['rows'][number] = props.creating
    ? {
          title: '',
          start_month: props.reportDay,
          end_month: props.reportDay,
          key_results: [],
          completed_key_results: [],
          completed_months: [],
          raci: {},
          on_hold: false,
          tor_references: [],
      }
    : props.rows[props.index];
const heading = ref<HTMLHeadingElement>();
const form = useForm({
    task: props.index + 1,
    title: task.title,
    start_month: task.start_month,
    end_month: task.end_month,
    key_results: [...task.key_results],
    tor_references: [
        task.tor_references[0] ?? '',
        task.tor_references[1] ?? '',
    ],
    raci: Object.fromEntries(
        props.roles.map(({ code }) => [code, task.raci[code] ?? '']),
    ),
});
const outside = computed(() =>
    task.completed_months.filter(
        (d) => d < form.start_month || d > form.end_month,
    ),
);
const duration = computed(() => form.end_month - form.start_month + 1);
const validDates = computed(
    () =>
        Number.isInteger(form.start_month) &&
        Number.isInteger(form.end_month) &&
        form.start_month >= 1 &&
        duration.value >= 1 &&
        form.end_month <= props.days,
);
const impact = computed(() => {
    if (
        props.creating ||
        !validDates.value ||
        outside.value.length ||
        (task.start_month === form.start_month &&
            task.end_month === form.end_month)
    ) {
        return null;
    }

    return scheduleImpact(task, duration.value, form.key_results);
});
const acknowledged = ref(false);
watch(impact, () => {
    acknowledged.value = false;
});
const blocked = computed(
    () =>
        !validDates.value ||
        outside.value.length > 0 ||
        (!!impact.value?.transition && !acknowledged.value),
);
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved task edits?'))
    );
}
function close() {
    if (canClose()) {
        emit('close');
    }
}
function remove() {
    if (props.creating || form.processing || props.rows.length <= 1) {
        return;
    }

    form.transform(() => ({ task: props.index + 1 })).delete(removeTask.url(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
function save() {
    if (confirming.value || !form.isDirty || form.processing || blocked.value) {
        return;
    }

    form.transform((data) => ({
        ...data,
        tor_references: data.tor_references
            .map((v) => v.trim())
            .filter(Boolean),
    })).submit(props.creating ? addTask() : updateTask(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
function beforeLeave(event: BeforeUnloadEvent) {
    if (form.isDirty) {
        event.preventDefault();
    }
}
onMounted(() => {
    heading.value?.focus({ preventScroll: true });
    window.addEventListener('beforeunload', beforeLeave);
});
onUnmounted(() => window.removeEventListener('beforeunload', beforeLeave));
defineExpose({ canClose, close });
</script>
<template>
    <aside
        aria-label="Task inspector"
        class="absolute inset-0 z-20 flex flex-col border-l border-slate-200 bg-white text-[13px] text-slate-800 shadow-lg md:static md:w-[390px] md:shrink-0"
    >
        <header
            class="flex items-center gap-2.5 border-b border-slate-200 px-5 py-3.5"
        >
            <SlidersHorizontal :size="16" class="text-teal-800" />
            <h2
                ref="heading"
                tabindex="-1"
                class="text-base font-semibold outline-none"
            >
                {{ creating ? 'New task' : 'Task inspector' }}
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >Task {{ form.task }}</span
            >
            <button
                aria-label="Close task inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
                <label v-if="creating" class="block font-semibold"
                    >Position
                    <select v-model.number="form.task" class="field mt-1.5">
                        <option
                            v-for="(row, i) in rows"
                            :key="i"
                            :value="i + 1"
                        >
                            Before {{ i + 1 }} · {{ row.title }}
                        </option>
                        <option :value="rows.length + 1">
                            At the end · Task {{ rows.length + 1 }}
                        </option>
                    </select></label
                >
                <label class="block font-semibold"
                    >Task name<input
                        v-model="form.title"
                        required
                        maxlength="100"
                        class="field mt-1.5"
                /></label>
                <div>
                    <div class="mb-1.5 flex items-center justify-between">
                        <h3>Schedule</h3>
                        <span class="text-xs text-slate-500"
                            >{{ task.completed_months.length }} of
                            {{ Math.max(0, duration) }} days complete</span
                        >
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="period"
                            >Start day<input
                                aria-label="Start day"
                                v-model.number="form.start_month"
                                type="number"
                                min="1"
                                :max="days"
                                required
                        /></label>
                        <label class="period"
                            >End day<input
                                aria-label="End day"
                                v-model.number="form.end_month"
                                type="number"
                                :min="form.start_month"
                                :max="days"
                                required
                        /></label>
                    </div>
                    <p
                        v-if="!validDates"
                        role="alert"
                        class="mt-2 text-xs text-red-700"
                    >
                        Choose days 1–{{ days }} with the end on or after the
                        start.
                    </p>
                    <p
                        v-else-if="outside.length"
                        role="alert"
                        class="mt-1 text-xs text-red-700"
                    >
                        Reopen recorded days {{ outside.join(', ') }} before
                        removing them from the schedule.
                    </p>
                    <div
                        v-else-if="impact"
                        class="mt-3 space-y-1 rounded-lg border p-3 text-xs leading-5"
                        :class="
                            impact.transition
                                ? 'border-amber-300 bg-amber-50 text-amber-950'
                                : 'border-slate-200 bg-slate-50 text-slate-700'
                        "
                    >
                        <div role="status" aria-live="polite">
                            <p class="text-[13px] font-semibold">
                                {{
                                    impact.transition
                                        ? 'Task ' +
                                          form.task +
                                          ' will ' +
                                          (impact.transition === 'complete'
                                              ? 'be marked complete'
                                              : 'reopen')
                                        : 'Schedule change'
                                }}
                            </p>
                            <p>
                                Days {{ task.start_month }}–{{ task.end_month }}
                                →
                                {{
                                    form.start_month === form.end_month
                                        ? 'Day ' + form.start_month
                                        : 'Days ' +
                                          form.start_month +
                                          '–' +
                                          form.end_month
                                }}
                            </p>
                            <p>
                                {{ impact.recorded }} of {{ impact.original }} →
                                {{ impact.recorded }} of {{ duration }} days
                                complete. Recorded work stays the same.
                            </p>
                            <p v-if="impact.fill.length">
                                Objective circles will fill for
                                {{ impact.fill.join(', ') }}.
                            </p>
                            <p v-if="impact.reopen.length">
                                Objective circles will reopen for
                                {{ impact.reopen.join(', ') }}.
                            </p>
                            <p v-if="task.on_hold">This task stays on hold.</p>
                        </div>
                        <label
                            v-if="impact.transition"
                            class="flex cursor-pointer items-center gap-2 border-t border-amber-200 pt-2 font-semibold"
                            ><input
                                type="checkbox"
                                class="accent-teal-700"
                                v-model="acknowledged"
                            />I understand this status change</label
                        >
                    </div>
                </div>
                <fieldset>
                    <legend>Objectives served</legend>
                    <div class="mt-2 grid grid-cols-2 gap-1.5">
                        <label
                            v-for="group in groups"
                            :key="group.id"
                            :title="group.target"
                            class="flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-200 p-2 text-xs has-checked:border-teal-200 has-checked:bg-teal-50 has-checked:text-teal-900"
                        >
                            <input
                                type="checkbox"
                                class="accent-teal-700"
                                :value="group.id"
                                v-model="form.key_results"
                            />
                            <b>{{ group.id }}</b
                            >{{ group.short_label }}
                        </label>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>TOR references</legend>
                    <input
                        v-for="(_, i) in form.tor_references"
                        :key="i"
                        v-model="form.tor_references[i]"
                        :aria-label="'Reference ' + (i + 1)"
                        class="field mt-1.5"
                        maxlength="80"
                        placeholder="Optional reference"
                    />
                </fieldset>
                <RoleAssignments v-model="form.raci" :roles="roles" />
            </div>
            <div class="border-t border-slate-200 px-5 py-3">
                <p
                    v-for="error in form.errors"
                    :key="error"
                    role="alert"
                    class="mb-1 text-red-700"
                >
                    {{ error }}
                </p>
                <div
                    v-if="confirming"
                    class="rounded-lg border border-red-200 bg-red-50 p-3"
                    role="alert"
                >
                    <p class="font-semibold text-red-900">
                        Remove Task {{ index + 1 }} · {{ task.title }}?
                    </p>
                    <p class="my-2 text-xs text-red-900">
                        This removes its
                        {{ task.completed_months.length }} recorded days,
                        objective links and assignments. Undo restores the saved
                        row.
                    </p>
                    <div class="flex items-center justify-between">
                        <button
                            type="button"
                            :disabled="form.processing"
                            @click="confirming = false"
                        >
                            Keep task</button
                        ><button
                            type="button"
                            :disabled="form.processing"
                            @click="remove"
                            class="rounded-md bg-red-700 px-3 py-2 font-semibold text-white"
                        >
                            Confirm removal
                        </button>
                    </div>
                </div>
                <div v-else class="flex items-center justify-between">
                    <button
                        v-if="!creating"
                        type="button"
                        class="text-red-700 disabled:opacity-40"
                        :disabled="
                            form.processing || rows.length <= 1 || form.isDirty
                        "
                        :title="
                            form.isDirty
                                ? 'Save or cancel your edits first.'
                                : rows.length <= 1
                                  ? 'Keep at least one task.'
                                  : 'Remove this task from the draft.'
                        "
                        @click="confirming = true"
                    >
                        Remove task
                    </button>
                    <button
                        type="button"
                        @click="close"
                        class="px-2 py-2 font-medium text-slate-600"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing || !form.isDirty || blocked"
                        class="flex items-center gap-2 rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white disabled:opacity-50"
                    >
                        <Check :size="15" />{{
                            form.processing
                                ? 'Saving…'
                                : creating
                                  ? 'Add task'
                                  : 'Apply changes'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </aside>
</template>
<style scoped>
h3,
legend {
    font-weight: 600;
}
.field,
.period {
    border: 1px solid #dce3ea;
    border-radius: 7px;
    padding: 8px 10px;
    width: 100%;
    font-weight: 400;
}
.period {
    display: flex;
    align-items: center;
    justify-content: space-between;
    color: #53657a;
    font-size: 12px;
}
.period input {
    width: 56px;
    text-align: right;
    font-weight: 600;
    color: #17293a;
}
button,
select {
    cursor: pointer;
}
button:disabled {
    cursor: default;
}
input:focus-visible,
select:focus-visible {
    outline: 2px solid #0d9488;
}
</style>
