<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';

import type { GridData } from '@/composables/useGridInspection';
import { updateSummary } from '@/routes/studio';

const props = defineProps<Pick<GridData, 'summary'> & { index: number }>();
const emit = defineEmits<{ close: []; choose: [index: number] }>();
const heading = ref<HTMLHeadingElement>();
const row = props.summary[props.index];
const form = useForm({ heading: row.heading, note: row.note });
const colors: Record<string, string> = {
    complete: 'bg-green-100 text-green-900',
    in_progress: 'bg-amber-100 text-amber-900',
    on_hold: 'bg-red-100 text-red-900',
};
function choose(index: number) {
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
    if (!form.isDirty || form.processing) {
        return;
    }

    form.patch(updateSummary.url(), {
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
                    <h3 class="font-semibold">Page preview</h3>
                    <button
                        type="button"
                        v-for="(item, i) in summary"
                        :key="item.heading"
                        :aria-pressed="i === index"
                        @click="choose(i)"
                        class="block w-full rounded-lg border p-3 text-left"
                        :class="
                            i === index
                                ? 'border-teal-600 bg-teal-50/50'
                                : 'border-slate-200 hover:border-teal-400'
                        "
                    >
                        <span class="flex items-center justify-between">
                            <span
                                class="rounded px-2 py-0.5 text-xs font-semibold"
                                :class="colors[item.status]"
                                >{{ item.heading }}</span
                            >
                            <span class="text-xs text-slate-500">{{
                                i === index
                                    ? 'Editing'
                                    : item.heading === 'Startup'
                                      ? 'Dashboard'
                                      : item.heading === 'Progress'
                                        ? 'Timeline'
                                        : 'Risk inspector'
                            }}</span>
                        </span>
                        <span
                            class="mt-1.5 block text-xs leading-4.5 break-words"
                            >{{ item.automatic }}
                            {{ i === index ? form.note : item.note }}</span
                        >
                    </button>
                </div>
                <div class="border-t border-slate-200 pt-4">
                    <div class="flex items-center justify-between">
                        <label for="forecast-note" class="font-semibold"
                            >{{ row.heading }}
                            {{
                                index === 0 ? 'note (optional)' : 'forecast'
                            }}</label
                        >
                        <span class="text-xs text-slate-500"
                            >{{ form.note.length }} / {{ row.limit }}</span
                        >
                    </div>
                    <textarea
                        id="forecast-note"
                        v-model="form.note"
                        :required="index !== 0"
                        :maxlength="row.limit"
                        rows="4"
                        placeholder="Add a short note"
                        class="mt-2 block w-full rounded-lg border border-slate-300 p-3 focus:outline-teal-700"
                    ></textarea>
                    <p class="mt-2 text-xs leading-5 text-slate-600">
                        {{
                            index === 0
                                ? 'Funding figures update from the dashboard. Your note follows them.'
                                : index === 1
                                  ? 'Task counts update from the timeline. Edit the outlook here.'
                                  : 'This note is shared with the risk inspector. Review the owner and deadline when the risk changes.'
                        }}
                    </p>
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
button:enabled {
    cursor: pointer;
}
</style>
