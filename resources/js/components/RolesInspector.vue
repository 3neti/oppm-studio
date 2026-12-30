<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';

import { assignments, options, assignmentWarnings } from '@/composables/raci';
import type { GridData } from '@/composables/useGridInspection';
import { addRole, removeRole, updateRoles } from '@/routes/studio';

const props = defineProps<
    Pick<GridData, 'roles' | 'rows' | 'risks'> & {
        index: number;
        creating: boolean;
    }
>();
const emit = defineEmits<{ close: []; choose: [index: number] }>();
const heading = ref<HTMLHeadingElement>();
const confirming = ref(false);
const code = computed(() =>
    props.creating ? 'new' : props.roles[props.index].code,
);
const columns = props.creating
    ? [...props.roles, { code: 'new', name: '' }]
    : props.roles;
function links(section: 'tasks' | 'risks') {
    return form[section].filter((row) => row[code.value]).length;
}
function matrix(rows: { raci: Record<string, string> }[]) {
    return rows.map((row) =>
        Object.fromEntries(
            columns.map((role) => [role.code, row.raci[role.code] ?? '']),
        ),
    );
}
const form = useForm({
    newCode: '',
    names: Object.fromEntries(columns.map((role) => [role.code, role.name])),
    tasks: matrix(props.rows),
    risks: matrix(props.risks),
});
const sections = ['tasks', 'risks'] as const;
const section = ref<(typeof sections)[number]>('tasks');
const entries = computed(() =>
    section.value === 'tasks' ? props.rows : props.risks,
);
const problems = computed(() => ({
    tasks: form.tasks.map(assignmentWarnings),
    risks: form.risks.map(assignmentWarnings),
}));
const counts = computed(() =>
    ['R', 'A', 'C', 'I'].map((key) => ({
        key,
        label: options[key],
        count: form[section.value].filter((row) =>
            row[code.value].includes(key),
        ).length,
    })),
);
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved role edits?'))
    );
}
function close() {
    if (canClose()) {
        emit('close');
    }
}
function remove() {
    form.transform(() => ({ code: code.value })).delete(removeRole.url(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
function save() {
    if (!form.isDirty || form.processing) {
        return;
    }

    if (props.creating) {
        form.transform((data) => ({
            code: data.newCode.toUpperCase(),
            name: data.names.new,
            tasks: data.tasks.map((row) => row.new),
            risks: data.risks.map((row) => row.new),
        })).post(addRole.url(), {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });

        return;
    }

    form.transform((data) => data).patch(updateRoles.url(), {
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
        aria-label="Roles &amp; RACI"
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
                Roles &amp; RACI
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >{{ creating ? 'New role' : code }}</span
            >
            <button
                aria-label="Close roles inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div
                :inert="confirming"
                class="flex min-h-0 flex-1 flex-col overflow-y-auto"
            >
                <div class="space-y-3 px-5 pt-4">
                    <label v-if="creating" class="block font-semibold"
                        >Role code<input
                            required
                            v-model="form.newCode"
                            class="uppercase"
                            placeholder="QA"
                            maxlength="3"
                            pattern="[A-Za-z][A-Za-z0-9]{0,2}"
                            title="Start with a letter and use up to three letters or digits"
                    /></label>
                    <div
                        v-else
                        :style="{
                            gridTemplateColumns:
                                'repeat(' + roles.length + ',minmax(0,1fr))',
                        }"
                        class="grid gap-1 rounded-lg bg-slate-100 p-1"
                    >
                        <button
                            v-for="(item, i) in roles"
                            :key="item.code"
                            type="button"
                            :aria-pressed="index === i"
                            :title="form.names[item.code]"
                            @click="emit('choose', i)"
                            class="rounded-md py-1.5 text-xs font-semibold"
                            :class="
                                index === i
                                    ? 'bg-teal-800 text-white'
                                    : 'text-slate-600 hover:bg-white'
                            "
                        >
                            {{ item.code }}
                        </button>
                    </div>
                    <label class="block font-semibold"
                        >Role name<input
                            required
                            v-model="form.names[code]"
                            maxlength="24"
                    /></label>
                    <div class="flex gap-2 border-b border-slate-200">
                        <button
                            type="button"
                            v-for="tab in sections"
                            :key="tab"
                            @click="section = tab"
                            :aria-pressed="section === tab"
                            class="flex-1 border-b-2 pb-2 font-semibold capitalize"
                            :class="
                                section === tab
                                    ? 'border-teal-700 text-teal-800'
                                    : 'border-transparent text-slate-500'
                            "
                        >
                            {{ tab }} ({{ form[tab].length }})<span
                                v-if="problems[tab].some((row) => row.length)"
                                class="text-amber-700"
                            >
                                · Review</span
                            >
                        </button>
                    </div>
                    <div class="grid grid-cols-4 gap-1">
                        <div
                            v-for="item in counts"
                            :key="item.key"
                            class="rounded-md py-2 text-center"
                            :class="
                                ['R', 'A'].includes(item.key)
                                    ? 'bg-teal-50 text-teal-900'
                                    : 'bg-slate-100 text-slate-700'
                            "
                        >
                            <b class="text-base">{{ item.count }}</b>
                            <div class="text-[11px]">{{ item.label }}</div>
                        </div>
                    </div>
                    <p class="text-xs text-slate-500">
                        A/R counts toward both responsibilities.
                    </p>
                </div>
                <div class="px-5 py-2">
                    <label
                        v-for="(entry, i) in entries"
                        :key="section + i"
                        class="flex items-center gap-2 border-b border-slate-100 py-1 text-xs"
                    >
                        <span
                            class="w-5 shrink-0 rounded py-0.5 text-center font-semibold"
                            :class="
                                'status' in entry
                                    ? entry.status === 'immediate'
                                        ? 'bg-red-100 text-red-900'
                                        : entry.status === 'resolved'
                                          ? 'bg-green-100 text-green-900'
                                          : 'bg-amber-100 text-amber-900'
                                    : 'text-slate-500'
                            "
                            >{{
                                section === 'risks' ? risks[i].id : i + 1
                            }}</span
                        >
                        <span class="flex-1"
                            >{{ entry.title
                            }}<span
                                v-for="warning in problems[section][i]"
                                :key="warning"
                                class="block text-[11px] text-amber-800"
                                >{{ warning }}</span
                            ></span
                        >
                        <select
                            v-model="form[section][i][code]"
                            :aria-label="entry.title"
                            class="w-16 cursor-pointer rounded border border-slate-200 px-1 py-1 font-semibold"
                            :class="
                                ['A', 'R', 'A/R'].includes(
                                    form[section][i][code],
                                )
                                    ? 'bg-teal-50 text-teal-800'
                                    : 'text-slate-600'
                            "
                        >
                            <option value="">—</option>
                            <option
                                v-for="key in assignments"
                                :key="key"
                                :value="key"
                                :title="options[key]"
                            >
                                {{ key }}
                            </option>
                        </select></label
                    >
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
                <div v-if="confirming" class="space-y-2 text-sm">
                    <p>
                        Remove <b>{{ code }} · {{ form.names[code] }}</b
                        >? Assignments to clear · Tasks ({{ links('tasks') }}) ·
                        Risks ({{ links('risks') }}). Other roles stay assigned.
                    </p>
                    <div class="flex justify-between">
                        <button type="button" @click="confirming = false">
                            Keep role
                        </button>
                        <button
                            type="button"
                            class="rounded-lg bg-red-700 px-4 py-2 font-semibold text-white"
                            :disabled="form.processing || form.isDirty"
                            @click="remove"
                        >
                            Confirm removal
                        </button>
                    </div>
                </div>
                <div v-else class="flex items-center justify-between">
                    <button
                        v-if="!creating"
                        type="button"
                        class="text-xs font-semibold text-red-700 disabled:opacity-40"
                        :disabled="
                            roles.length === 1 ||
                            form.processing ||
                            form.isDirty
                        "
                        @click="confirming = true"
                    >
                        Remove role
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
                                  ? 'Add role'
                                  : 'Apply changes'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </aside>
</template>
<style scoped>
input {
    display: block;
    margin-top: 5px;
    width: 100%;
    font-weight: 400;
    border: 1px solid #dce3ea;
    border-radius: 7px;
    padding: 7px 10px;
}
input:focus-visible,
button:focus-visible {
    outline: 2px solid #0d9488;
}

button:enabled {
    cursor: pointer;
}
</style>
