<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';

import type { GridData } from '@/composables/useGridInspection';
import {
    addObjective,
    removeObjective,
    updateObjective,
} from '@/routes/studio';

const props = defineProps<
    Pick<GridData, 'groups' | 'rows' | 'risks'> & {
        index: number;
        creating?: string;
    }
>();
const emit = defineEmits<{
    close: [];
    choose: [index: number];
    inspect: [row: number];
}>();
const heading = ref<HTMLHeadingElement>();
const confirming = ref(false);
const selectedOnly = ref(false);
const group = props.creating
    ? { id: props.creating, short_label: '', target: '' }
    : props.groups[props.index];
const form = useForm({
    id: group.id,
    tasks: [] as number[],
    impacts: Object.fromEntries(props.risks.map((r) => [r.id, ''])) as Record<
        string,
        string
    >,
    short_label: group.short_label,
    target: group.target,
});
const tasks = computed(() =>
    props.rows
        .map((task, index) => ({ task, index }))
        .filter(({ task }) => task.key_results.includes(group.id)),
);
const complete = computed(
    () =>
        tasks.value.filter(({ task }) =>
            task.completed_key_results.includes(group.id),
        ).length,
);
const impacts = computed(() =>
    props.risks
        .map((risk, index) => ({
            risk,
            index,
            impact: risk.objective_impact[group.id],
        }))
        .filter(({ impact }) => impact),
);
function inspect(row: number) {
    if (canClose()) {
        emit('inspect', row);
    }
}
function choose(index: number) {
    if (index !== props.index && canClose()) {
        emit('choose', index);
    }
}
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved objective edits?'))
    );
}
function close() {
    if (canClose()) {
        emit('close');
    }
}
function remove() {
    if (!confirming.value || props.creating || form.processing) {
return;
}

    form.transform(() => ({ id: group.id })).delete(removeObjective.url(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
function save() {
    if (confirming.value || !form.isDirty || form.processing) {
        return;
    }

    form.submit(props.creating ? addObjective() : updateObjective(), {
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
        aria-label="Objective inspector"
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
                {{ creating ? 'New objective' : 'Objective inspector' }}
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >{{ group.id }}</span
            >
            <button
                aria-label="Close objective inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
                <div
                    v-if="!creating"
                    class="grid grid-cols-6 gap-1 rounded-lg bg-slate-100 p-1"
                >
                    <button
                        v-for="(item, i) in groups"
                        :key="item.id"
                        type="button"
                        :aria-pressed="index === i"
                        :title="item.short_label"
                        @click="choose(i)"
                        class="rounded-md py-1.5 text-xs font-semibold"
                        :class="
                            index === i
                                ? 'bg-teal-800 text-white'
                                : 'text-slate-600 hover:bg-white'
                        "
                    >
                        {{ item.id }}
                    </button>
                </div>
                <label class="block font-semibold"
                    >Objective name<input
                        required
                        v-model="form.short_label"
                        maxlength="24"
                /></label>
                <label class="block font-semibold"
                    >Target or reference<input
                        required
                        v-model="form.target"
                        maxlength="48"
                /></label>
                <template v-if="creating">
                    <fieldset>
                        <legend class="font-semibold">
                            Link tasks · {{ form.tasks.length }} selected
                            <button
                                type="button"
                                class="ml-3 text-xs font-semibold text-teal-800"
                                :aria-pressed="selectedOnly"
                                @click="selectedOnly = !selectedOnly"
                            >
                                {{
                                    selectedOnly ? 'Show all' : 'Show selected'
                                }}
                            </button>
                        </legend>
                        <p class="mt-1 text-xs text-slate-500">
                            Completed tasks fill their circles automatically.
                        </p>
                        <div
                            class="mt-2 max-h-64 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200"
                        >
                            <p
                                v-if="selectedOnly && !form.tasks.length"
                                class="p-3 text-slate-500"
                            >
                                No tasks selected.
                            </p>
                            <label
                                v-for="(task, i) in rows"
                                v-show="
                                    !selectedOnly || form.tasks.includes(i + 1)
                                "
                                :key="i"
                                class="flex cursor-pointer items-center gap-2 px-2 py-2 text-xs has-checked:bg-teal-50"
                                ><input
                                    type="checkbox"
                                    class="accent-teal-700"
                                    v-model="form.tasks"
                                    :value="i + 1"
                                /><span class="w-4 text-slate-500">{{
                                    i + 1
                                }}</span
                                >{{ task.title }}</label
                            >
                        </div>
                    </fieldset>
                    <fieldset v-if="risks.length">
                        <legend class="font-semibold">Risk impact</legend>
                        <label
                            v-for="risk in risks"
                            :key="risk.id"
                            class="flex items-center gap-2 py-1.5 text-xs"
                            ><b>{{ risk.id }}</b
                            ><span class="flex-1">{{ risk.title }}</span
                            ><select
                                :aria-label="'Risk ' + risk.id"
                                v-model="form.impacts[risk.id]"
                                class="rounded-md border border-slate-200 p-1.5 text-teal-800"
                            >
                                <option value="">– None</option>
                                <option value="direct">● Direct</option>
                                <option value="indirect">○ Indirect</option>
                            </select></label
                        >
                    </fieldset>
                </template>
                <template v-else>
                    <section>
                        <div class="mb-2 flex items-center justify-between">
                            <h3 class="font-semibold">Linked tasks</h3>
                            <span class="text-xs font-medium text-teal-800"
                                >{{ complete }} of
                                {{ tasks.length }} complete</span
                            >
                        </div>
                        <div class="mb-2 flex gap-1" aria-hidden="true">
                            <span
                                v-for="{ task, index: i } in tasks"
                                :key="i"
                                class="h-1.5 flex-1 rounded-sm"
                                :class="
                                    task.completed_key_results.includes(
                                        group.id,
                                    )
                                        ? 'bg-green-600'
                                        : task.completed_months.length
                                          ? 'bg-amber-400'
                                          : 'bg-slate-200'
                                "
                            ></span>
                        </div>
                        <p class="mb-1 text-xs text-slate-500">
                            Circles fill when all scheduled days are complete.
                        </p>
                        <button
                            v-for="{ task, index: i } in tasks"
                            :key="i"
                            type="button"
                            @click="inspect(i)"
                            class="link"
                        >
                            <span
                                class="w-4 shrink-0 text-center font-semibold text-slate-500"
                                >{{ i + 1 }}</span
                            >
                            <span
                                class="size-2.5 shrink-0 rounded-full border"
                                :class="
                                    task.completed_key_results.includes(
                                        group.id,
                                    )
                                        ? 'border-green-600 bg-green-600'
                                        : task.completed_months.length
                                          ? 'border-amber-600'
                                          : 'border-slate-400'
                                "
                            ></span>
                            <span class="flex-1">{{ task.title }}</span>
                            <span class="text-[11px] text-slate-500"
                                >{{ task.completed_months.length }}/{{
                                    task.end_month - task.start_month + 1
                                }}</span
                            >
                        </button>
                    </section>
                    <section>
                        <h3 class="mb-1 font-semibold">Risk impact</h3>
                        <button
                            v-for="{ risk, index: i, impact } in impacts"
                            :key="risk.id"
                            type="button"
                            class="link"
                            @click="inspect(rows.length + i)"
                        >
                            <span
                                class="w-5 shrink-0 rounded py-0.5 text-center font-semibold"
                                :class="
                                    risk.status === 'immediate'
                                        ? 'bg-red-100 text-red-900'
                                        : risk.status === 'resolved'
                                          ? 'bg-green-100 text-green-900'
                                          : 'bg-amber-100 text-amber-900'
                                "
                                >{{ risk.id }}</span
                            >
                            <span class="flex-1">{{ risk.title }}</span
                            ><span class="text-[11px] text-teal-800">{{
                                impact === 'direct' ? '● Direct' : '○ Indirect'
                            }}</span>
                        </button>
                        <p v-if="!impacts.length">No linked risks.</p>
                    </section>
                </template>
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
                        Remove {{ group.id }} · {{ group.short_label }}?
                    </p>
                    <p class="my-2 text-xs text-red-900">
                        This unlinks {{ tasks.length }} tasks and
                        {{ impacts.length }} risks. Recorded days stay intact.
                        Undo restores the column and its links.
                    </p>
                    <div class="flex items-center justify-between">
                        <button
                            type="button"
                            :disabled="form.processing"
                            @click="confirming = false"
                        >
                            Keep objective</button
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
                            form.processing ||
                            form.isDirty ||
                            groups.length <= 1
                        "
                        :title="
                            groups.length <= 1
                                ? 'Keep at least one objective.'
                                : form.isDirty
                                  ? 'Save or cancel edits first.'
                                  : 'Remove objective'
                        "
                        @click="confirming = true"
                    >
                        Remove objective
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
                        :disabled="form.processing || !form.isDirty"
                        class="flex items-center gap-2 rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white disabled:opacity-50"
                    >
                        <Check :size="15" />{{
                            form.processing
                                ? 'Saving…'
                                : creating
                                  ? 'Add objective'
                                  : 'Apply changes'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </aside>
</template>
<style scoped>
input:not([type='checkbox']) {
    display: block;
    margin-top: 5px;
    width: 100%;
    font-weight: 400;
    border: 1px solid #dce3ea;
    border-radius: 7px;
    padding: 7px 10px;
}
.link {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 7px;
    text-align: left;
    border-bottom: 1px solid #f1f5f9;
    padding: 5px 0;
    font-size: 12px;
    line-height: 16px;
}
.link:hover {
    background: #f0fdfa;
}
input:focus-visible,
button:focus-visible {
    outline: 2px solid #0d9488;
}

button:enabled {
    cursor: pointer;
}
</style>
