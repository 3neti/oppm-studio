<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import StudioSetupEditor from '@/components/StudioSetupEditor.vue';

const props = defineProps<{
    objectives: { label: string; target: string }[];
    roles: { code: string; name: string }[];
    objectiveCapacity: number;
    roleCapacity: number;
}>();
const emit = defineEmits<{
    objective: [index: number, label: string, target: string];
    role: [index: number, code: string, name: string];
    remove: [kind: 'objective' | 'role', index: number];
}>();
const editing = defineModel<boolean>('editing', { required: true });
const first = ref<HTMLInputElement>();
type Kind = 'objective' | 'role';
const draft = ref<{
    kind: Kind;
    index: number;
    primary: string;
    secondary: string;
    adding: boolean;
}>();
const duplicate = computed(
    () =>
        draft.value?.kind === 'role' &&
        props.roles.some(
            (role, i) =>
                i !== draft.value?.index &&
                role.code === draft.value?.secondary.trim().toUpperCase(),
        ),
);
const columns = computed(() => [
    {
        kind: 'objective' as const,
        title: 'Objectives',
        x: 36,
        width: 57,
        height: 178,
        capacity: props.objectiveCapacity,
        names: props.objectives.map((row) => row.label),
    },
    {
        kind: 'role' as const,
        title: 'Roles',
        x: 620.25,
        width: 95.25,
        height: 69,
        capacity: props.roleCapacity,
        names: props.roles.map((row) => row.name),
    },
]);
async function open(kind: Kind, index: number) {
    const item =
        kind === 'objective' ? props.objectives[index] : props.roles[index];
    draft.value = {
        kind,
        index,
        adding: !item,
        primary: item ? ('label' in item ? item.label : item.name) : '',
        secondary: item ? ('target' in item ? item.target : item.code) : '',
    };
    editing.value = true;
    await nextTick();
    first.value?.form?.scrollIntoView({ block: 'nearest' });
    first.value?.focus({ preventScroll: true });
    first.value?.select();
}
function close() {
    draft.value = undefined;
    editing.value = false;
}
function save() {
    if (!draft.value || duplicate.value) {
        return;
    }

    const { kind, index, primary, secondary } = draft.value;

    if (!primary.trim() || !secondary.trim()) {
        return;
    }

    if (kind === 'objective') {
        emit('objective', index, primary.trim(), secondary.trim());
    } else {
        emit('role', index, secondary.trim().toUpperCase(), primary.trim());
    }

    close();
}
</script>
<template>
    <g>
        <g v-for="col in columns" :key="col.kind">
            <g
                v-if="col.names.length < col.capacity"
                role="button"
                :aria-label="'Add ' + col.kind"
                tabindex="0"
                class="cursor-pointer fill-teal-50 hover:fill-teal-100 focus:fill-teal-100"
                @click="open(col.kind, col.names.length)"
                @keydown.enter.prevent="open(col.kind, col.names.length)"
                @keydown.space.prevent="open(col.kind, col.names.length)"
            >
                <rect
                    :x="col.x + 0.6"
                    y="86.25"
                    :width="col.width - 1.2"
                    height="9.55"
                />
                <text
                    :x="col.x + col.width / 2"
                    y="93.75"
                    text-anchor="middle"
                    font-size="7.5"
                    font-weight="700"
                    fill="#115e59"
                    >{{ col.title }} +</text
                >
            </g>
            <rect
                v-for="(name, i) in col.names"
                :key="i"
                :x="col.x + (i * col.width) / col.names.length"
                y="391"
                :width="col.width / col.names.length"
                :height="col.height"
                class="cursor-text fill-transparent hover:fill-teal-500/15 focus:fill-teal-500/15"
                :class="{
                    'active-column':
                        draft?.kind === col.kind && draft.index === i,
                }"
                tabindex="0"
                role="button"
                :aria-label="'Edit ' + col.kind + ' ' + (i + 1)"
                @click="open(col.kind, i)"
                @keydown.enter.prevent="open(col.kind, i)"
                @keydown.space.prevent="open(col.kind, i)"
            >
                <title>Edit {{ col.kind }} {{ i + 1 }} · {{ name }}</title>
            </rect>
        </g>
        <g v-if="draft">
            <rect
                x="31"
                y="41"
                width="690"
                height="533"
                fill="transparent"
                @click="close"
            />
            <StudioSetupEditor
                :x="draft.kind === 'objective' ? 96 : 384"
                y="357"
                width="234"
                height="165"
            >
                <form
                    class="rounded-md border border-teal-700 bg-white p-2.5 text-[9px] leading-tight whitespace-normal text-slate-800"
                    @submit.prevent="save"
                    @keydown.esc.stop.prevent="close"
                >
                    <strong class="mb-2 block text-[11px] text-teal-900"
                        >{{ draft.adding ? 'Add' : 'Edit' }} {{ draft.kind }}
                        {{ draft.index + 1 }}</strong
                    >
                    <label
                        >{{
                            draft.kind === 'objective'
                                ? 'Objective label'
                                : 'Role name'
                        }}
                        <input
                            ref="first"
                            v-model="draft.primary"
                            maxlength="24"
                            required
                            pattern=".*\S.*"
                        />
                    </label>
                    <label v-if="draft.kind === 'objective'"
                        >Objective target<input
                            v-model="draft.secondary"
                            required
                            maxlength="48"
                            pattern=".*\S.*"
                    /></label>
                    <label v-else
                        >Role code (1–3 letters or digits)<input
                            v-model="draft.secondary"
                            required
                            maxlength="3"
                            pattern="[A-Za-z][A-Za-z0-9]{0,2}"
                            title="Start with a letter"
                            class="uppercase"
                    /></label>
                    <p v-if="duplicate" role="alert" class="text-red-700">
                        That code is in use.
                    </p>
                    <div class="mt-2 flex items-center justify-end gap-3">
                        <button
                            v-if="!draft.adding && draft.index > 0"
                            type="button"
                            class="mr-auto text-red-700"
                            @click="
                                emit('remove', draft.kind, draft.index);
                                close();
                            "
                        >
                            Remove
                        </button>
                        <button type="button" @click="close">Cancel</button>
                        <button
                            type="submit"
                            class="rounded bg-teal-800 px-3 py-1 font-semibold text-white disabled:opacity-50"
                            :disabled="duplicate"
                        >
                            Done
                        </button>
                    </div>
                </form>
            </StudioSetupEditor>
        </g>
    </g>
</template>
<style scoped>
@reference "../../css/app.css";
.active-column {
    @apply fill-teal-500/15 stroke-teal-700;
}
input {
    @apply mt-0.5 mb-1.5 block w-full rounded border border-slate-300 px-1 py-0.5 text-[10px] focus:outline-teal-700;
}
</style>
