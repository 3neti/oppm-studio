<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { onMounted, onUnmounted, ref, watch } from 'vue';

import { updateHeader } from '@/routes/studio';

const props = defineProps<{
    header: {
        project: string;
        project_leader: string;
        day: number;
        objective: string;
    };
    days: number;
}>();
const emit = defineEmits<{ close: [] }>();
const heading = ref<HTMLHeadingElement>();
const form = useForm({ ...props.header });
watch(
    () => form.day,
    (day) => {
        if (Number.isInteger(day) && day >= 1 && day <= props.days) {
            form.project = form.project.replace(
                /Day [0-9]+ simulation$/,
                'Day ' + day + ' simulation',
            );
        }
    },
);
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved header edits?'))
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

    form.patch(updateHeader.url(), {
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
        aria-label="Project header"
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
                Project header
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >Day {{ form.day }}</span
            >
            <button
                aria-label="Close header inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
                <section
                    class="rounded-xl border border-teal-100 bg-teal-50/60 p-4 break-words"
                >
                    <div
                        class="flex items-center justify-between text-xs text-teal-800"
                    >
                        <span class="font-semibold">Work plan preview</span
                        ><span>Day {{ form.day }} of {{ days }}</span>
                    </div>
                    <h3 class="mt-3 text-base font-semibold">
                        {{ form.project }}
                    </h3>
                    <p class="mt-1 text-xs text-slate-600">
                        Led by {{ form.project_leader }}
                    </p>
                    <p class="mt-3 border-t border-teal-100 pt-3 leading-5">
                        {{ form.objective }}
                    </p>
                </section>
                <label
                    >Project name<input
                        v-model="form.project"
                        required
                        maxlength="64"
                /></label>
                <label
                    >Project leader<input
                        v-model="form.project_leader"
                        required
                        maxlength="36"
                /></label>
                <div>
                    <div class="flex items-center justify-between">
                        <label for="report-day">Reporting day</label>
                        <div class="flex items-center gap-2">
                            <input
                                id="report-day"
                                class="max-w-18 text-center"
                                type="number"
                                min="1"
                                :max="days"
                                required
                                v-model.number="form.day"
                            /><span class="whitespace-nowrap"
                                >of {{ days }}</span
                            >
                        </div>
                    </div>
                    <div class="mt-3 flex gap-1" aria-hidden="true">
                        <span
                            v-for="d in days"
                            :key="d"
                            class="h-1.5 flex-1 rounded-sm"
                            :class="
                                d <= form.day ? 'bg-teal-700' : 'bg-slate-200'
                            "
                        ></span>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">
                        Changing the report date leaves the schedule and
                        completed work unchanged.
                    </p>
                </div>
                <div>
                    <div class="flex items-center justify-between">
                        <label for="project-objective">Project objective</label
                        ><span class="text-xs text-slate-500"
                            >{{ form.objective.length }} / 180</span
                        >
                    </div>
                    <textarea
                        id="project-objective"
                        v-model="form.objective"
                        rows="4"
                        maxlength="180"
                        required
                    ></textarea>
                    <p class="mt-2 text-xs leading-5 text-slate-500">
                        Review names and deadlines in the forecast if the
                        project leader or reporting day changes.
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
label {
    font-weight: 600;
    display: block;
}
input,
textarea {
    display: block;
    padding: 8px 10px;
    border: 1px solid #dce3ea;
    border-radius: 7px;
    font-weight: 400;
    width: 100%;
    margin-top: 6px;
}
input:focus-visible,
textarea:focus-visible {
    outline: 2px solid #0d9488;
}

button:enabled {
    cursor: pointer;
}
</style>
