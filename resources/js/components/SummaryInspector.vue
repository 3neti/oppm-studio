<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { onMounted, onUnmounted, ref, computed } from 'vue';

import type { GridData } from '@/composables/useGridInspection';
import { changeForecast, updateSummary } from '@/routes/studio';

const props = defineProps<
    Pick<GridData, 'summary' | 'risks'> & {
        index: number;
        capacity: number;
        editing: boolean;
        hidden: string[];
    }
>();
const emit = defineEmits<{ close: []; choose: [index: number] }>();
const heading = ref<HTMLHeadingElement>();
const row = props.summary[props.index];
const mode = ref<'edit' | 'add' | 'remove'>('edit');
const form = useForm({
    heading: row.heading,
    note: row.note,
    manual_forecast: row.manual_forecast,
    status: row.status,
    source: '',
});
const custom = (name: string) =>
    !['Startup', 'Progress'].includes(name) && !name.startsWith('Risk ');
const availableRisks = computed(() =>
    props.risks
        .map((risk) => 'Risk ' + risk.id)
        .filter(
            (name) =>
                !props.hidden.includes(name) &&
                !props.summary.some((entry) => entry.heading === name),
        ),
);
const restoring = computed(() => props.hidden.includes(form.source));
const limit = computed(() => (mode.value === 'add' ? 160 : row.limit));
function startAdd() {
    mode.value = 'add';
    form.heading = '';
    form.note = '';
    form.status = 'in_progress';
    form.clearErrors();
}
function back() {
    mode.value = 'edit';
    form.reset();
    form.clearErrors();
}

const colors: Record<string, string> = {
    complete: 'bg-green-100 text-green-900',
    in_progress: 'bg-amber-100 text-amber-900',
    on_hold: 'bg-red-100 text-red-900',
};
function choose(index: number) {
    if (mode.value !== 'edit' && canClose()) {
        back();
    }

    if (index !== props.index && canClose()) {
        emit('choose', index);
    }
}
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved forecast edits?'))
    );
}
function close() {
    if (canClose()) {
        emit('close');
    }
}
function save() {
    if (form.processing) {
        return;
    }

    if (mode.value !== 'edit') {
        const action =
            mode.value === 'remove'
                ? 'remove'
                : restoring.value
                  ? 'restore'
                  : form.source
                    ? 'link'
                    : 'add';
        form.transform((data) => ({
            action,
            heading: data.source || data.heading,
            note:
                action === 'remove' || action === 'restore' ? null : data.note,
            status: data.status,
        })).patch(changeForecast.url(), {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });

        return;
    }

    if (!form.isDirty) {
        return;
    }

    form.transform((data) => data).patch(updateSummary.url(), {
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
        aria-label="Summary &amp; Forecast"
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
                Summary &amp; Forecast
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >Task 7</span
            >
            <button
                aria-label="Close summary inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold">
                            Page preview · {{ summary.length }}/{{ capacity }}
                        </h3>
                        <button
                            v-if="editing"
                            type="button"
                            class="font-semibold text-teal-800 disabled:text-slate-400"
                            :disabled="
                                summary.length >= capacity ||
                                form.processing ||
                                form.isDirty ||
                                mode !== 'edit'
                            "
                            @click="startAdd"
                        >
                            + Add entry
                        </button>
                    </div>
                    <button
                        type="button"
                        v-for="(item, i) in summary"
                        :key="item.heading"
                        :aria-pressed="i === index && mode !== 'add'"
                        @click="choose(i)"
                        class="block w-full rounded-lg border p-3 text-left"
                        :class="
                            i === index && mode !== 'add'
                                ? 'border-teal-600 bg-teal-50/50'
                                : 'border-slate-200 hover:border-teal-400'
                        "
                    >
                        <span class="flex items-center justify-between">
                            <span
                                class="rounded px-2 py-0.5 text-xs font-semibold"
                                :class="
                                    colors[
                                        i === index && mode === 'edit'
                                            ? form.status
                                            : item.status
                                    ]
                                "
                                >{{ item.heading }}</span
                            >
                            <span class="text-xs text-slate-500">{{
                                i === index && mode !== 'add'
                                    ? 'Editing'
                                    : item.heading === 'Startup'
                                      ? 'Dashboard'
                                      : item.heading === 'Progress'
                                        ? 'Timeline'
                                        : custom(item.heading)
                                          ? 'Custom'
                                          : 'Risk inspector'
                            }}</span>
                        </span>
                        <span
                            class="mt-1.5 block text-xs leading-4.5 break-words"
                            >{{
                                item.commentary &&
                                !(i === index && mode === 'edit'
                                    ? form.manual_forecast
                                    : item.manual_forecast)
                                    ? item.commentary
                                    : [
                                          item.automatic,
                                          i === index && mode !== 'add'
                                              ? form.note
                                              : item.note,
                                      ]
                                          .filter(Boolean)
                                          .join(' ')
                            }}</span
                        >
                    </button>
                </div>
                <div
                    v-if="mode === 'remove'"
                    class="space-y-2 rounded-lg bg-red-50 p-4"
                >
                    <h3 class="font-semibold text-red-900">
                        Remove {{ row.heading }}?
                    </h3>
                    <p>
                        {{
                            custom(row.heading)
                                ? 'This removes the custom entry. You can undo this change.'
                                : 'Only the forecast row will be removed. You can restore it later without losing its source or note.'
                        }}
                    </p>
                </div>
                <div v-else class="space-y-3 border-t border-slate-200 pt-4">
                    <template v-if="mode === 'add'">
                        <label class="block font-semibold"
                            >Entry source<select
                                class="mt-1 block w-full rounded-md border border-slate-300 p-2 font-normal"
                                v-model="form.source"
                            >
                                <option value="">Custom entry</option>
                                <option
                                    v-for="name in hidden"
                                    :key="name"
                                    :value="name"
                                >
                                    Restore {{ name }}
                                </option>
                                <option
                                    v-for="name in availableRisks"
                                    :key="name"
                                    :value="name"
                                >
                                    Link {{ name }}
                                </option>
                            </select></label
                        >
                        <label v-if="!form.source" class="block font-semibold"
                            >Heading<input
                                required
                                maxlength="12"
                                class="mt-1 block w-full rounded-md border border-slate-300 p-2 font-normal"
                                v-model="form.heading"
                        /></label>
                    </template>
                    <label
                        v-if="
                            mode === 'add' ? !form.source : custom(row.heading)
                        "
                        class="block font-semibold"
                        >Status<select
                            v-model="form.status"
                            class="mt-1 block w-full rounded-md border border-slate-300 p-2 font-normal"
                        >
                            <option value="complete">Complete</option>
                            <option value="in_progress">In progress</option>
                            <option value="on_hold">On hold</option>
                        </select></label
                    >
                    <p v-if="restoring">
                        The saved note and current source data will return to
                        the page.
                    </p>
                    <template v-else>
                        <div
                            v-if="mode === 'edit' && row.commentary"
                            class="space-y-2 rounded-lg bg-teal-50 p-3 text-teal-950"
                        >
                            <h3 class="font-semibold">Live risk commentary</h3>
                            <p class="text-xs leading-5">
                                {{ row.commentary }}
                            </p>
                            <p class="text-xs">
                                R = Responsible · A = Accountable
                            </p>
                            <label class="flex items-center gap-2 font-semibold"
                                ><input
                                    type="checkbox"
                                    v-model="form.manual_forecast"
                                    class="accent-teal-700"
                                />Use written note instead</label
                            >
                        </div>
                        <div
                            v-if="mode === 'edit' && row.note_warnings.length"
                            class="space-y-1.5 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs leading-5 text-amber-950"
                            role="status"
                        >
                            <h3 class="font-semibold">
                                {{
                                    !row.commentary || form.manual_forecast
                                        ? 'Review written note'
                                        : 'Saved note needs review'
                                }}
                            </h3>
                            <ul class="list-disc pl-4">
                                <li
                                    v-for="warning in row.note_warnings"
                                    :key="warning"
                                >
                                    {{ warning }}
                                </li>
                            </ul>
                            <p
                                v-if="
                                    (!row.commentary || form.manual_forecast) &&
                                    form.note !== row.note
                                "
                            >
                                Changes will be checked when you apply them.
                            </p>
                            <template v-else-if="!row.commentary">
                                <template
                                    v-if="
                                        row.suggestion &&
                                        row.suggestion.length <= row.limit
                                    "
                                >
                                    <p class="font-semibold">
                                        Suggested wording
                                    </p>
                                    <p>{{ row.suggestion }}</p>
                                    <button
                                        type="button"
                                        class="rounded-md border border-amber-300 bg-white px-2.5 py-1.5 font-semibold"
                                        @click="form.note = row.suggestion"
                                    >
                                        Use suggested wording
                                    </button>
                                </template>
                                <p v-else>
                                    Review the written note below against the
                                    current plan.
                                </p>
                            </template>
                            <button
                                v-else-if="form.manual_forecast"
                                class="rounded-md border border-amber-300 bg-white px-2.5 py-1.5 font-semibold"
                                type="button"
                                @click="form.manual_forecast = false"
                            >
                                Use live commentary
                            </button>
                            <p v-else>
                                The page uses live commentary. Your written note
                                stays saved.
                            </p>
                        </div>
                        <div class="flex justify-between">
                            <label for="forecast-note" class="font-semibold">{{
                                mode === 'add'
                                    ? 'Forecast note'
                                    : row.commentary
                                      ? 'Written note'
                                      : row.heading === 'Startup'
                                        ? 'Startup note (optional)'
                                        : row.heading + ' forecast'
                            }}</label
                            ><span class="text-xs text-slate-500"
                                >{{ form.note.length }} / {{ limit }}</span
                            >
                        </div>
                        <textarea
                            id="forecast-note"
                            :readonly="
                                mode === 'edit' &&
                                !!row.commentary &&
                                !form.manual_forecast
                            "
                            :class="{
                                'bg-slate-50 text-slate-500':
                                    mode === 'edit' &&
                                    row.commentary &&
                                    !form.manual_forecast,
                            }"
                            v-model="form.note"
                            :required="
                                mode === 'add' || row.heading !== 'Startup'
                            "
                            :maxlength="limit"
                            rows="4"
                            placeholder="Add a short note"
                            class="block w-full rounded-lg border border-slate-300 p-3 focus:outline-teal-700"
                        ></textarea>
                        <p
                            v-if="mode === 'edit' && !custom(row.heading)"
                            class="text-xs leading-5 text-slate-600"
                        >
                            {{
                                row.heading === 'Startup'
                                    ? 'Funding figures update from the dashboard. Your note follows them.'
                                    : row.heading === 'Progress'
                                      ? 'Task counts update from the timeline. Edit the outlook here.'
                                      : 'Edit the action, deadline and responsibilities in the risk inspector. Written notes stay as entered.'
                            }}
                        </p>
                    </template>
                    <button
                        v-if="editing && mode === 'edit'"
                        type="button"
                        class="font-semibold text-red-700 disabled:opacity-40"
                        :disabled="
                            form.processing ||
                            form.isDirty ||
                            summary.length <= 1
                        "
                        @click="mode = 'remove'"
                    >
                        Remove entry
                    </button>
                </div>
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
                        @click="mode === 'edit' ? close() : back()"
                        class="px-2 py-2 font-medium text-slate-600"
                    >
                        {{ mode === 'edit' ? 'Cancel' : 'Back' }}
                    </button>
                    <button
                        type="submit"
                        :disabled="
                            form.processing ||
                            (mode === 'edit' && !form.isDirty)
                        "
                        :class="
                            mode === 'remove' ? 'bg-red-700' : 'bg-teal-800'
                        "
                        class="flex items-center gap-2 rounded-lg px-4 py-2 font-semibold text-white disabled:opacity-50"
                    >
                        <Check :size="15" />{{
                            form.processing
                                ? 'Saving…'
                                : mode === 'remove'
                                  ? 'Confirm removal'
                                  : mode === 'add'
                                    ? restoring
                                        ? 'Restore entry'
                                        : 'Add entry'
                                    : 'Apply changes'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </aside>
</template>
<style scoped>
button:enabled {
    cursor: pointer;
}
</style>
