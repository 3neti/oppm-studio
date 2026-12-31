<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { watch, onMounted, onUnmounted, ref, computed } from 'vue';

import { scheduleImpact } from '@/composables/scheduleImpact';
import type { GridData } from '@/composables/useGridInspection';
import { changePeriod, updateTimeline } from '@/routes/studio';

const props = defineProps<
    Pick<GridData, 'rows' | 'risks'> & {
        day: number;
        reportDay: number;
        capacity: number;
        milestones: string[];
        periodDays?: number;
        dates?: string[];
    }
>();
const emit = defineEmits<{
    close: [];
    choose: [day: number];
    inspect: [row: number];
}>();
const heading = ref<HTMLHeadingElement>();
const unit = computed(() => ((props.periodDays ?? 1) > 1 ? 'Period' : 'Day'));
const form = useForm({ milestones: [...props.milestones] });
const scheduled = computed(() =>
    props.rows
        .map((task, index) => ({
            task,
            index,
            done: task.completed_months.includes(props.day),
        }))
        .filter(
            ({ task }) =>
                task.start_month <= props.day && task.end_month >= props.day,
        ),
);
const completed = computed(
    () => scheduled.value.filter((row) => row.done).length,
);
const action = ref<'before' | 'after' | 'remove'>();
const removing = computed(() => action.value === 'remove');
const position = computed(() => props.day + Number(action.value === 'after'));
const removalBlock = computed(() => {
    if (props.milestones.length === 1) {
        return 'Keep at least one day.';
    }

    if (completed.value) {
        return 'Reopen recorded work before removing this day.';
    }

    if (
        scheduled.value.some(({ task }) => task.start_month === task.end_month)
    ) {
        return 'Reschedule single-day tasks before removing this day.';
    }

    if (props.milestones[props.day - 1]) {
        return 'Move or clear the milestone before removing this day.';
    }

    return '';
});
const affected = computed(() =>
    props.rows.flatMap((task, index) => {
        const start = task.start_month,
            end = task.end_month;

        if (
            position.value > end ||
            (removing.value ? start > position.value : start >= position.value)
        ) {
            return [];
        }

        const impact = scheduleImpact(
            task,
            end - start + 1 + (removing.value ? -1 : 1),
        );

        return [{ ...impact, number: index + 1 }];
    }),
);
const transitions = computed(() =>
    affected.value.filter((item) => item.transition),
);
const acknowledged = ref(false);
watch([action, position], () => {
    acknowledged.value = false;
});
const needsReview = computed(
    () => transitions.value.length > 0 && !acknowledged.value,
);
function applyPeriod() {
    if (!action.value || form.processing || form.isDirty || needsReview.value) {
        return;
    }

    form.transform(() => ({
        day: props.day,
        days: props.milestones.length,
        action: action.value,
    })).patch(changePeriod.url(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => {
            action.value = undefined;
        },
    });
}
function move(event: Event) {
    const destination = Number((event.target as HTMLSelectElement).value);

    if (destination === props.day || form.milestones[destination - 1]) {
        return;
    }

    form.milestones[destination - 1] = form.milestones[props.day - 1];
    form.milestones[props.day - 1] = '';
    emit('choose', destination);
}
function inspect(index: number) {
    if (canClose()) {
        emit('inspect', index);
    }
}
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved timeline edits?'))
    );
}
function close() {
    if (canClose()) {
        emit('close');
    }
}
function save() {
    if (!form.isDirty || form.processing) {
        return;
    }

    form.transform((data) => data).patch(updateTimeline.url(), {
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
        aria-label="Timeline inspector"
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
                Timeline inspector
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >{{ unit }} {{ day
                }}{{ dates?.[day - 1] ? ' · ' + dates[day - 1] : '' }}</span
            >
            <button
                aria-label="Close timeline inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
                <section>
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold">
                            Project {{ unit.toLowerCase() }}s
                        </h3>
                        <span class="text-xs text-slate-500"
                            >Reporting on {{ unit }} {{ reportDay }}</span
                        >
                    </div>
                    <div class="mt-2 grid grid-cols-7 gap-1">
                        <button
                            type="button"
                            v-for="(label, i) in form.milestones"
                            :key="i"
                            :aria-pressed="day === i + 1"
                            :aria-label="unit + ' ' + (i + 1)"
                            :title="label"
                            @click="
                                action = undefined;
                                emit('choose', i + 1);
                            "
                            class="flex h-12 flex-col items-center justify-center rounded-md border"
                            :class="
                                i + 1 === day
                                    ? 'border-teal-800 bg-teal-800 text-white'
                                    : label
                                      ? 'border-teal-200 bg-teal-50 text-teal-900'
                                      : 'border-slate-200 hover:bg-slate-50'
                            "
                        >
                            <span class="font-semibold">{{ i + 1 }}</span>
                            <span
                                v-if="label"
                                class="max-w-full truncate text-[9px]"
                                >{{ label }}</span
                            >
                        </button>
                    </div>
                </section>
                <section class="rounded-lg border border-slate-200 p-3">
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold">Timeline periods</h3>
                        <span class="text-xs text-slate-500"
                            >{{ milestones.length }} / {{ capacity }}
                            {{ unit.toLowerCase() }}s</span
                        >
                    </div>
                    <div v-if="!action" class="mt-2 space-y-2">
                        <div class="flex gap-2 text-xs font-semibold">
                            <button
                                v-for="side in ['before', 'after'] as const"
                                :key="side"
                                type="button"
                                class="flex-1 rounded-md bg-teal-50 py-2 text-teal-900 disabled:opacity-40"
                                :disabled="
                                    form.isDirty ||
                                    form.processing ||
                                    milestones.length >= capacity
                                "
                                @click="action = side"
                            >
                                Insert {{ side }}
                            </button>
                            <button
                                type="button"
                                class="rounded-md px-2 text-red-700 disabled:opacity-40"
                                :disabled="
                                    !!removalBlock ||
                                    form.isDirty ||
                                    form.processing
                                "
                                @click="action = 'remove'"
                            >
                                Remove day
                            </button>
                        </div>
                        <p class="text-xs text-slate-500">
                            {{
                                form.isDirty
                                    ? 'Apply milestone changes first.'
                                    : removalBlock
                            }}
                        </p>
                    </div>
                    <div v-else class="mt-2 space-y-2 text-xs leading-5">
                        <p class="font-semibold">
                            {{ removing ? 'Remove' : 'Insert' }} {{ unit }}
                            {{ position }} · {{ milestones.length }} →
                            {{ milestones.length + (removing ? -1 : 1) }}
                            {{ unit.toLowerCase() }}s
                        </p>
                        <p v-if="removing">
                            This clears {{ scheduled.length }} scheduled
                            squares. Later work and milestones move one day
                            earlier.
                        </p>
                        <p v-else>
                            Later work and milestones move one day forward.
                            Tasks spanning the new day gain an open square ({{
                                affected.length
                            }}).
                        </p>
                        <div
                            v-if="transitions.length"
                            class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-950"
                        >
                            <div role="status">
                                <p class="font-semibold">
                                    Tasks that will
                                    {{
                                        removing
                                            ? 'be marked complete'
                                            : 'reopen'
                                    }}
                                </p>
                                <p
                                    v-for="item in transitions"
                                    :key="item.number"
                                >
                                    Task {{ item.number
                                    }}<span v-if="item.fill.length">
                                        · Fill {{ item.fill.join(', ') }}</span
                                    ><span v-if="item.reopen.length">
                                        · Reopen
                                        {{ item.reopen.join(', ') }}</span
                                    >
                                </p>
                                <p>Recorded work stays the same.</p>
                            </div>
                            <label
                                class="mt-2 flex cursor-pointer items-center gap-2 border-t border-amber-200 pt-2 font-semibold"
                                ><input
                                    v-model="acknowledged"
                                    type="checkbox"
                                    class="accent-teal-700"
                                />I understand these status changes</label
                            >
                        </div>
                        <p
                            v-if="
                                removing &&
                                risks.some((risk) => risk.review_day === day)
                            "
                            class="font-semibold text-amber-900"
                        >
                            Removing this day clears the review date for
                            {{
                                risks
                                    .filter((risk) => risk.review_day === day)
                                    .map((risk) => 'Risk ' + risk.id)
                                    .join(', ')
                            }}.
                        </p>
                        <p class="text-amber-800">
                            Review dates in notes and risk descriptions. They
                            stay as written.
                        </p>
                        <div class="flex justify-between">
                            <button
                                type="button"
                                :disabled="form.processing"
                                @click="action = undefined"
                            >
                                Back</button
                            ><button
                                type="button"
                                :disabled="
                                    form.processing ||
                                    form.isDirty ||
                                    needsReview
                                "
                                class="rounded-md px-3 py-2 font-semibold text-white disabled:opacity-40"
                                :class="removing ? 'bg-red-700' : 'bg-teal-800'"
                                @click="applyPeriod"
                            >
                                {{
                                    removing ? 'Confirm removal' : 'Insert day'
                                }}
                            </button>
                        </div>
                    </div>
                </section>
                <section class="rounded-lg border border-slate-200 p-3">
                    <div class="flex items-center justify-between">
                        <label for="milestone">Milestone</label>
                        <button
                            type="button"
                            v-if="form.milestones[day - 1]"
                            class="text-xs font-medium text-teal-800"
                            @click="form.milestones[day - 1] = ''"
                        >
                            Clear
                        </button>
                    </div>
                    <div class="mt-2 flex gap-2">
                        <input
                            id="milestone"
                            maxlength="10"
                            class="min-w-0 flex-1"
                            v-model="form.milestones[day - 1]"
                            placeholder="Add a label"
                        />
                        <select
                            aria-label="Milestone day"
                            :value="day"
                            :disabled="!form.milestones[day - 1]"
                            @change="move"
                        >
                            <option
                                v-for="(label, i) in form.milestones"
                                :key="i"
                                :disabled="!!label && i + 1 !== day"
                                :value="i + 1"
                            >
                                {{ unit }} {{ i + 1 }}
                            </option>
                        </select>
                    </div>
                    <p class="mt-2 text-xs leading-5 text-slate-500">
                        Moving a milestone leaves task dates and recorded work
                        unchanged.
                    </p>
                </section>
                <section>
                    <div class="flex justify-between">
                        <h3 class="font-semibold">
                            {{ unit }} {{ day }} · Scheduled tasks
                        </h3>
                        <span class="text-xs font-medium text-teal-800"
                            >{{ completed }} of
                            {{ scheduled.length }} complete</span
                        >
                    </div>
                    <div class="mt-2 divide-y divide-slate-100">
                        <button
                            v-for="{ task, index, done } in scheduled"
                            :key="index"
                            type="button"
                            @click="inspect(index)"
                            class="flex w-full items-center gap-2 py-2 text-left text-xs hover:bg-teal-50"
                        >
                            <span
                                class="w-4 shrink-0 text-center text-slate-500"
                                >{{ index + 1 }}</span
                            >
                            <span
                                class="size-2.5 shrink-0 rounded-xs border"
                                :class="
                                    done
                                        ? 'border-green-600 bg-green-600'
                                        : task.on_hold
                                          ? 'border-red-600'
                                          : 'border-slate-400'
                                "
                            ></span>
                            <span class="flex-1">{{ task.title }}</span>
                            <span
                                class="text-[11px]"
                                :class="
                                    !done && task.end_month === day
                                        ? 'rounded bg-teal-50 px-1.5 py-0.5 font-semibold text-teal-800'
                                        : 'text-slate-500'
                                "
                                >{{
                                    task.on_hold
                                        ? 'On hold'
                                        : done
                                          ? 'Done'
                                          : task.end_month === day
                                            ? 'Due'
                                            : task.start_month === day
                                              ? 'Starts'
                                              : 'Open'
                                }}</span
                            >
                        </button>
                        <p v-if="!scheduled.length" class="text-slate-500">
                            No tasks scheduled.
                        </p>
                    </div>
                </section>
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
                <div class="flex items-center justify-between">
                    <button
                        type="button"
                        @click="close"
                        class="px-2 py-2 font-medium text-slate-600"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing || !form.isDirty"
                        class="flex items-center gap-2 rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white disabled:opacity-50"
                    >
                        <Check :size="15" />{{
                            form.processing ? 'Saving…' : 'Apply changes'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </aside>
</template>
<style scoped>
label {
    font-weight: 600;
}
input,
select {
    border: 1px solid #dce3ea;
    border-radius: 7px;
    padding: 7px 10px;
}
button:enabled,
select:enabled {
    cursor: pointer;
}
input:focus-visible,
select:focus-visible,
button:focus-visible {
    outline: 2px solid #0d9488;
}
</style>
