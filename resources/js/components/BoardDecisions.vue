<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, nextTick } from 'vue';

import BoardArchive from '@/components/BoardArchive.vue';
import BoardMeetingSummary from '@/components/BoardMeetingSummary.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import {
    decisionRegister,
    localDay,
    statuses,
} from '@/composables/decisionRegister';
import { recordDecision } from '@/routes/studio';

export type BoardDecision = {
    id: string;
    date: string;
    outcome: 'Approved' | 'Deferred' | 'Rejected';
    decision: string;
    owner: string;
    action: string;
    due: string;
    closedOn: string | null;
};
const props = defineProps<{
    project: string;
    items: BoardDecision[];
    reviews: WeeklyReview[];
    revision: string;
    owners: string[];
    question?: string;
    next?: string;
}>();
const emit = defineEmits<{ review: [] }>();
const dialog = ref<HTMLDialogElement>();
const editing = ref(false);
const notice = ref('');
const today = localDay();
const form = useForm({
    date: today,
    due: props.next && props.next >= today ? props.next : '',
    outcome: '',
    decision: '',
    owner: '',
    action: '',
    revision: props.revision,
});
const asOf = ref(today);
const owner = ref('');
const filter = ref('All');
const register = computed(() =>
    decisionRegister(props.items, props.reviews, asOf.value || today),
);
const owned = computed(() =>
    register.value.filter((item) => !owner.value || item.owner === owner.value),
);
const visible = computed(() =>
    owned.value.filter(
        (item) => filter.value === 'All' || item.status === filter.value,
    ),
);
function clearFilters() {
    owner.value = '';
    filter.value = 'All';
    asOf.value = today;
}
const summarizing = ref(false);
const archive = ref(false);
function open(summary = false, browsing = false) {
    archive.value = browsing;
    summarizing.value = summary;
    clearFilters();
    form.reset();
    form.clearErrors();
    editing.value = !browsing && !props.items.length;
    notice.value = '';
    dialog.value?.showModal();
}
function cancel() {
    if (
        form.processing ||
        (form.isDirty && !window.confirm('Discard this unsaved decision?'))
    ) {
        return;
    }

    form.reset();

    if (editing.value && props.items.length) {
        editing.value = false;
    } else {
        dialog.value?.close();
        archive.value = false;
    }
}
function save() {
    form.transform((data) => ({ ...data, revision: props.revision })).post(
        recordDecision.url(),
        {
            preserveScroll: true,
            onSuccess: () => {
                clearFilters();
                asOf.value = form.date > today ? form.date : today;
                notice.value =
                    'Decision recorded. The follow-up will appear in the next eligible weekly review.';
                form.defaults({
                    date: form.date,
                    due: form.due,
                    decision: '',
                    owner: '',
                    outcome: '',
                    action: '',
                    revision: props.revision,
                });
                form.reset();
                editing.value = false;
                nextTick(() => dialog.value?.scrollTo(0, 0));
            },
        },
    );
}
defineExpose({ open, isOpen: () => !!dialog.value?.open });
</script>
<template>
    <dialog
        ref="dialog"
        :class="archive ? 'w-[64rem]' : editing ? 'w-[34rem]' : 'w-[44rem]'"
        aria-labelledby="decision-title"
        class="m-auto max-h-[90dvh] max-w-[95vw] rounded-2xl bg-[#f5faf7] p-5 text-sm text-[#123d35] shadow-xl backdrop:bg-slate-950/35 sm:p-6"
        @cancel.prevent="cancel"
        @keydown.stop
    >
        <div class="flex items-center justify-between gap-3">
            <div>
                <p
                    class="text-xs font-semibold tracking-wider text-teal-700 uppercase"
                >
                    Private · Execution Map
                </p>
                <h2 id="decision-title" class="mt-1 text-2xl font-semibold">
                    {{
                        archive
                            ? 'Board reporting archive'
                            : summarizing
                              ? 'Board meeting summary'
                              : 'Board decisions'
                    }}
                </h2>
            </div>
            <button
                type="button"
                class="cursor-pointer underline"
                @click="cancel"
            >
                {{ editing && items.length ? 'Cancel' : 'Close' }}
            </button>
        </div>
        <BoardArchive
            :project="project"
            v-if="archive && reviews.length"
            :revision="revision"
            :reviews="reviews"
        />
        <BoardMeetingSummary
            v-else-if="summarizing"
            :revision="revision"
            :project="project"
            :items="items"
            :reviews="reviews"
        />
        <form
            v-else-if="editing"
            class="mt-4 grid gap-3"
            @submit.prevent="save"
        >
            <p v-if="question" class="rounded-lg bg-teal-100/70 p-3">
                <strong>Discussion question</strong><br />{{ question }}
            </p>
            <div class="grid grid-cols-2 gap-3">
                <label
                    >Decision date<input
                        v-model="form.date"
                        type="date"
                        required
                /></label>
                <label
                    >Outcome<select v-model="form.outcome" required>
                        <option disabled value="">Choose outcome</option>
                        <option>Approved</option>
                        <option>Deferred</option>
                        <option>Rejected</option>
                    </select></label
                >
            </div>
            <label
                >Board decision<input
                    v-model.trim="form.decision"
                    required
                    maxlength="280"
                    placeholder="Record the board’s actual ruling"
            /></label>
            <div class="grid grid-cols-2 gap-3">
                <label
                    >Accountable owner<input
                        v-model.trim="form.owner"
                        list="decision-owners"
                        required
                        maxlength="60"
                        placeholder="Name or role"
                /></label>
                <datalist id="decision-owners">
                    <option
                        v-for="owner in owners"
                        :key="owner"
                        :value="owner"
                    />
                </datalist>
                <label
                    >Due date<input
                        v-model="form.due"
                        required
                        type="date"
                        :min="form.date"
                /></label>
            </div>
            <label
                >Follow-up action<input
                    v-model.trim="form.action"
                    required
                    maxlength="160"
                    placeholder="What must the owner deliver?"
            /></label>
            <p v-if="form.hasErrors" role="alert" class="text-red-800">
                {{ Object.values(form.errors)[0] }}
            </p>
            <p class="text-xs">
                Saved with this plan and included in Studio YAML exports.
            </p>
            <button
                class="cursor-pointer rounded-lg bg-teal-800 p-3 font-semibold text-white"
                :disabled="form.processing"
            >
                Record decision
            </button>
        </form>
        <template v-else>
            <p
                v-if="notice"
                role="status"
                class="mt-3 rounded-lg bg-teal-100 p-3"
            >
                {{ notice }}
            </p>
            <div class="my-4 flex flex-wrap gap-3">
                <button
                    class="cursor-pointer rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white"
                    @click="
                        notice = '';
                        editing = true;
                    "
                >
                    New decision
                </button>
                <button
                    class="cursor-pointer underline"
                    @click="
                        dialog?.close();
                        emit('review');
                    "
                >
                    Go to weekly review
                </button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <label
                    >Accountability history<select
                        v-model="owner"
                        aria-label="Filter by owner"
                        @change="filter = 'All'"
                    >
                        <option value="">All owners</option>
                        <option
                            v-for="name in [
                                ...new Set(items.map((item) => item.owner)),
                            ].sort()"
                            :key="name"
                        >
                            {{ name }}
                        </option>
                    </select></label
                >
                <label
                    >As of<input
                        v-model="asOf"
                        type="date"
                        @blur="asOf ||= today"
                /></label>
            </div>
            <div class="my-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                <button
                    v-for="name in ['All', ...statuses]"
                    :key="name"
                    :aria-pressed="filter === name"
                    class="cursor-pointer rounded-lg border border-teal-900/20 bg-white p-2 text-left text-xs font-semibold aria-pressed:bg-teal-900 aria-pressed:text-white"
                    @click="filter = name"
                >
                    {{ name }}
                    <span class="block text-xl">{{
                        name === 'All'
                            ? owned.length
                            : owned.filter((row) => row.status === name).length
                    }}</span>
                </button>
            </div>
            <p v-if="!visible.length" role="status">
                No actions match these filters.
            </p>
            <article
                v-for="item in visible"
                :key="item.id"
                class="mt-3 rounded-xl border border-teal-900/15 bg-white p-4"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <strong>{{ item.owner }}</strong>
                    <span
                        class="rounded-full px-2 py-1 text-xs font-bold"
                        :class="
                            item.status === 'Overdue'
                                ? 'bg-red-100 text-red-900'
                                : item.status === 'Completed'
                                  ? 'bg-emerald-100 text-emerald-900'
                                  : 'bg-amber-100 text-amber-900'
                        "
                        >{{ item.status }} · Due {{ item.due }}</span
                    >
                </div>
                <h3 class="my-2 font-semibold">{{ item.action }}</h3>
                <p class="text-xs text-slate-700">
                    {{ item.outcome }} · {{ item.date }} · {{ item.decision }}
                </p>
                <ol
                    v-if="item.history.length"
                    class="mt-2 flex flex-wrap gap-2 border-t border-teal-900/10 pt-2 text-xs font-semibold"
                >
                    <li v-for="event in item.history" :key="event.date">
                        {{ event.date }} · {{ event.result }}
                    </li>
                </ol>
            </article>
        </template>
    </dialog>
</template>
<style scoped>
label {
    font-weight: 600;
    min-width: 0;
}
select,
input {
    display: block;
    width: 100%;
    min-width: 0;
    border: 1px solid #91aba4;
    background: white;
    padding: 9px;
    border-radius: 6px;
    margin-top: 4px;
    font-weight: 400;
}
article {
    overflow-wrap: anywhere;
}
</style>
