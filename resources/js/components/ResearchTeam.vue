<script setup lang="ts">
import { ref, nextTick } from 'vue';
import type { ResearchMember } from '@/composables/planningBrief';
const team = defineModel<ResearchMember[]>({ required: true });
const props = defineProps<{
    assigned: string[];
    disabled: boolean;
    months: number;
}>();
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
function setProfile(member: ResearchMember, basis: string) {
    if (basis !== 'full-time' && basis !== 'part-time') {
        delete member.capacity;

        return;
    }

    member.capacity = {
        basis,
        monthly_hours: basis === 'full-time' ? 160 : 80,
        limit: basis === 'full-time' ? 2 : 1,
        from: member.capacity?.from ?? 1,
        to: member.capacity?.to ?? props.months,
    };
}
function save() {
    const members = draft.value.map((member) => ({
        ...(member.capacity ? { capacity: { ...member.capacity } } : {}),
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

    if (
        members.some(
            ({ capacity: c }) => c && (c.from > c.to || c.to > props.months),
        )
    ) {
        error.value =
            'Availability must start on or before the end month within this project.';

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
                        R limit counts concurrent Responsible tasks. Full-time
                        starts at 2, part-time at 1. Edit limits and
                        availability by project month.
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
                        <div
                            class="col-span-full grid grid-cols-[1.6fr_1fr_1fr_1fr] items-end gap-2 rounded-lg bg-teal-50 p-2"
                        >
                            <label
                                >Availability<select
                                    class="mt-1 w-full rounded border border-teal-300 bg-white py-2 text-sm"
                                    :value="member.capacity?.basis ?? ''"
                                    @change="
                                        setProfile(
                                            member,
                                            ($event.target as HTMLSelectElement)
                                                .value,
                                        )
                                    "
                                >
                                    <option value="">Default</option>
                                    <option value="full-time">Full-time</option>
                                    <option value="part-time">Part-time</option>
                                </select></label
                            >
                            <template v-if="member.capacity">
                                <label
                                    >R limit<input
                                        type="number"
                                        required
                                        min="1"
                                        max="12"
                                        v-model.number="member.capacity.limit"
                                /></label>
                                <label
                                    >From<input
                                        type="number"
                                        required
                                        min="1"
                                        :max="months"
                                        v-model.number="member.capacity.from"
                                /></label>
                                <label
                                    >To<input
                                        type="number"
                                        required
                                        min="1"
                                        :max="months"
                                        v-model.number="member.capacity.to"
                                /></label>
                                <label
                                    class="col-span-full flex items-center justify-between gap-2"
                                    >Available hours / month<input
                                        style="width: 6rem"
                                        type="number"
                                        min="1"
                                        max="744"
                                        required
                                        v-model.number="
                                            member.capacity.monthly_hours
                                        "
                                /></label>
                            </template>
                            <span
                                v-else
                                class="col-span-3 text-xs text-teal-800"
                                >Project limit · Months 1–{{ months }}</span
                            >
                        </div>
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
