<script setup lang="ts">
import { ref, nextTick } from 'vue';
import type { ResearchMember } from '@/composables/planningBrief';
const team = defineModel<ResearchMember[]>({ required: true });
const props = defineProps<{ assigned: string[]; disabled: boolean }>();
const panel = ref<HTMLDialogElement>();
const draft = ref<(ResearchMember & { locked?: boolean })[]>([]);
const error = ref('');
function open() {
    error.value = '';
    draft.value = team.value.map((person) => ({
        ...person,
        locked: props.assigned.some(
            (n) => n.toLowerCase() === person.name.toLowerCase(),
        ),
    }));

    for (const name of props.assigned) {
        if (
            !draft.value.some(
                (person) => person.name.toLowerCase() === name.toLowerCase(),
            )
        ) {
            draft.value.push({
                name,
                locked: true,
                code: name === props.assigned[0] ? 'PL' : '',
                role: name === props.assigned[0] ? 'Project Leader' : '',
            });
        }
    }

    panel.value?.showModal();
}
function add() {
    draft.value.push({ name: '', code: '' });
    nextTick(() =>
        panel.value
            ?.querySelector<HTMLInputElement>(
                '#member-' + (draft.value.length - 1),
            )
            ?.focus(),
    );
}
function save() {
    const members = draft.value.map((member) => ({
        name: member.name.trim(),
        code: member.code.trim().toUpperCase(),
        ...(member.role?.trim() ? { role: member.role.trim() } : {}),
    }));

    if (
        members.length > 8 ||
        members.some((m) => !m.name || !/^[A-Z][A-Z0-9]{0,2}$/.test(m.code))
    ) {
        error.value =
            'Enter a name and 1–3 initials beginning with a letter for each of up to eight people.';

        return;
    }

    if (
        new Set(members.map((m) => m.name.toLowerCase())).size !==
            members.length ||
        new Set(members.map((m) => m.code)).size !== members.length
    ) {
        error.value =
            'Use a distinct name and unique initials for each team member.';

        return;
    }

    team.value = members;
    panel.value?.close();
}
</script>
<template>
    <div>
        <button
            type="button"
            :disabled="disabled"
            class="rounded-lg bg-teal-800 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50"
            @click="open"
        >
            Manage Team
        </button>
        <dialog
            ref="panel"
            aria-labelledby="team-heading"
            class="m-auto max-h-[90dvh] w-[min(94vw,44rem)] rounded-2xl bg-white text-teal-950 shadow-xl backdrop:bg-slate-950/50"
        >
            <form @submit.prevent="save">
                <header class="border-b border-teal-100 p-3 sm:p-4">
                    <p
                        class="text-xs font-semibold tracking-widest text-teal-700 uppercase"
                    >
                        Project team · {{ draft.length }} / 8
                    </p>
                    <h2 id="team-heading" class="text-xl font-bold">
                        Manage Team
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Set RACI per task. Assigned names stay locked.
                    </p>
                </header>
                <div class="divide-y divide-teal-100 px-4">
                    <div
                        v-for="(member, i) in draft"
                        :key="i"
                        class="grid grid-cols-[1fr_5rem] items-end gap-x-2 gap-y-1 py-1.5 sm:grid-cols-[1fr_5rem_1fr_4rem] sm:gap-y-2 sm:py-3"
                    >
                        <label
                            >Name<input
                                :id="'member-' + i"
                                v-model="member.name"
                                required
                                maxlength="24"
                                :readonly="member.locked"
                        /></label>
                        <label
                            >Initials<input
                                v-model="member.code"
                                required
                                maxlength="3"
                                class="uppercase"
                                placeholder="AB"
                        /></label>
                        <label
                            >Organizational role<input
                                v-model="member.role"
                                maxlength="48"
                                placeholder="Optional"
                        /></label>
                        <button
                            type="button"
                            class="py-2 text-xs font-semibold text-rose-800 disabled:text-slate-500"
                            :disabled="member.locked"
                            @click="draft.splice(i, 1)"
                        >
                            {{
                                i === 0
                                    ? 'Leader'
                                    : member.locked
                                      ? 'Assigned'
                                      : 'Remove'
                            }}
                        </button>
                    </div>
                </div>
                <footer
                    class="sticky bottom-0 border-t border-teal-100 bg-white p-3 sm:p-4"
                >
                    <p
                        v-if="error"
                        role="alert"
                        class="mb-2 text-sm text-rose-800"
                    >
                        {{ error }}
                    </p>
                    <div class="flex items-center gap-3 text-sm font-semibold">
                        <button
                            type="button"
                            class="mr-auto text-teal-800 disabled:opacity-40"
                            :disabled="draft.length >= 8"
                            @click="add"
                        >
                            + Add member
                        </button>
                        <button type="button" @click="panel?.close()">
                            Cancel
                        </button>
                        <button
                            class="rounded-lg bg-teal-800 px-3 py-2 text-white"
                        >
                            Save team
                        </button>
                    </div>
                </footer>
            </form>
        </dialog>
    </div>
</template>
<style scoped>
label {
    min-width: 0;
    font-size: 0.75rem;
    font-weight: 600;
}
input {
    display: block;
    width: 100%;
    border: 1px solid #94bcb7;
    border-radius: 0.4rem;
    padding: 0.45rem;
    font-size: 1rem;
    font-weight: 400;
}
input:read-only {
    background: #edf5f4;
}
</style>
