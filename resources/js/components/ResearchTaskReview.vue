<script setup lang="ts">
import { computed, ref } from 'vue';
import { reviewedResearch } from '@/composables/planningBrief';
import type {
    ResearchDecision,
    ResearchTask,
    DiscoveryReport,
} from '@/composables/planningBrief';
const props = defineProps<{
    tasks: ResearchTask[];
    sources: DiscoveryReport['sources'];
    months: number;
    busy: boolean;
}>();
const decisions = defineModel<Record<number, ResearchDecision>>({
    required: true,
});
const emit = defineEmits<{ back: []; preview: [] }>();
const editing = ref<{ index: number; task: ResearchTask }>();
const summary = computed(() =>
    reviewedResearch(props.tasks, decisions.value, props.months),
);
function displayed(i: number) {
    const decision = decisions.value[i];

    return decision?.status === 'modified' ? decision.task : props.tasks[i];
}
function decide(i: number, value?: ResearchDecision) {
    const next = { ...decisions.value };

    if (value) {
        next[i] = value;
    } else {
        delete next[i];
    }

    decisions.value = next;
    editing.value = undefined;
}
function save() {
    if (!editing.value) {
        return;
    }

    const { index, task } = editing.value;

    if (!task.title.trim()) {
        return;
    }

    decide(index, {
        status: 'modified',
        task: { ...task, title: task.title.trim() },
    });
}
</script>
<template>
    <section class="space-y-3" :inert="busy">
        <div class="rounded-xl bg-teal-950 p-4 text-white">
            <h3 class="text-lg font-semibold">Review research tasks</h3>
            <p class="my-1">
                Choose each task for your {{ months }}-month plan. Expand the
                evidence to check the agent’s reasoning.
            </p>
            <p role="status" class="font-semibold text-teal-100">
                {{ summary.accepted }} accepted ·
                {{ summary.modified }} modified ·
                {{ summary.rejected }} rejected ·
                {{ summary.pending }} undecided
            </p>
        </div>
        <article
            v-for="(original, i) in tasks"
            :key="i"
            :aria-label="'Research task ' + (i + 1)"
            class="min-w-0 rounded-xl border bg-white p-4"
            :class="
                decisions[i]?.status === 'rejected'
                    ? 'border-rose-200'
                    : 'border-teal-900/20'
            "
        >
            <div
                class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-700"
            >
                <span
                    >Task {{ i + 1 }} · M{{ displayed(i).start_month }}–{{
                        displayed(i).end_month
                    }}</span
                >
                <span class="capitalize">{{ displayed(i).objective }}</span>
                <span
                    class="rounded px-2 py-1 capitalize"
                    :class="
                        decisions[i]?.status === 'rejected'
                            ? 'bg-rose-100 text-rose-900'
                            : decisions[i]
                              ? 'bg-teal-100 text-teal-900'
                              : 'bg-slate-100'
                    "
                    >{{ decisions[i]?.status ?? 'Undecided' }}</span
                >
            </div>
            <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1 basis-96 wrap-anywhere">
                    <h4
                        class="font-semibold text-teal-950"
                        :class="{
                            'line-through': decisions[i]?.status === 'rejected',
                        }"
                    >
                        {{ displayed(i).title }}
                    </h4>
                    <details class="mt-1 text-sm">
                        <summary class="cursor-pointer text-teal-800">
                            Evidence · S{{ original.source }} ·
                            {{ sources[original.source - 1].title }}
                        </summary>
                        <p class="mt-2">{{ original.rationale }}</p>
                        <p class="my-2 text-slate-600">
                            {{ sources[original.source - 1].finding }}
                        </p>
                        <a
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline"
                            :href="sources[original.source - 1].url"
                            >Read source</a
                        >
                    </details>
                </div>
                <div v-if="!editing" class="flex flex-wrap gap-2">
                    <button
                        v-if="!decisions[i]"
                        @click="decide(i, { status: 'accepted' })"
                    >
                        Accept
                    </button>
                    <button
                        v-if="decisions[i]?.status !== 'rejected'"
                        @click="
                            editing = { index: i, task: { ...displayed(i) } }
                        "
                    >
                        Modify
                    </button>
                    <button
                        v-if="decisions[i]?.status !== 'rejected'"
                        class="text-rose-800"
                        @click="decide(i, { status: 'rejected' })"
                    >
                        Reject
                    </button>
                    <button v-if="decisions[i]" @click="decide(i)">
                        Reset
                    </button>
                </div>
            </div>
            <form
                v-if="editing?.index === i"
                class="mt-3 grid grid-cols-2 gap-3 rounded-lg bg-teal-50 p-3 sm:grid-cols-4"
                @submit.prevent="save"
            >
                <label class="col-span-full"
                    >Task title<textarea
                        v-model="editing.task.title"
                        rows="2"
                        required
                        maxlength="100"
                    />
                </label>
                <label
                    >Start month<input
                        v-model.number="editing.task.start_month"
                        type="number"
                        min="1"
                        :max="months"
                        required
                /></label>
                <label
                    >End month<input
                        v-model.number="editing.task.end_month"
                        type="number"
                        :min="editing.task.start_month"
                        :max="months"
                        required
                /></label>
                <label class="col-span-2"
                    >Objective<select v-model="editing.task.objective">
                        <option value="readiness">Readiness</option>
                        <option value="outcome">Outcome</option>
                    </select></label
                >
                <div class="col-span-full flex flex-wrap gap-2">
                    <button
                        class="primary"
                        :disabled="!editing.task.title.trim()"
                    >
                        Save changes</button
                    ><button type="button" @click="editing = undefined">
                        Cancel
                    </button>
                </div>
            </form>
        </article>
        <p v-if="summary.problem" role="alert" class="text-rose-800">
            {{ summary.problem }}
        </p>
        <p v-else-if="summary.pending">
            Decide on {{ summary.pending }} more
            {{ summary.pending === 1 ? 'task' : 'tasks' }} to preview your plan.
        </p>
        <p v-else>
            {{ summary.kept.length }} tasks will appear in your plan. Rejected
            tasks are excluded.
        </p>
        <div class="flex flex-wrap gap-3">
            <button :disabled="!!editing" @click="emit('back')">
                Revise inputs</button
            ><button
                class="primary"
                :disabled="!summary.ready || !!editing"
                @click="emit('preview')"
            >
                {{ busy ? 'Building…' : 'Preview Day 0 OPPM' }}
            </button>
        </div>
    </section>
</template>
<style scoped>
button {
    cursor: pointer;
    border: 1px solid #9bbcb5;
    border-radius: 8px;
    padding: 9px 13px;
    font-weight: 600;
    background: white;
}
button:hover {
    background: #e6f3ef;
}
.primary {
    background: #006750;
    color: white;
}
.primary:hover {
    background: #004e40;
}
button:disabled {
    opacity: 0.5;
    cursor: default;
}
input,
textarea,
select {
    display: block;
    min-width: 0;
    width: 100%;
    margin-top: 4px;
    border: 1px solid #8aada3;
    background: white;
    border-radius: 6px;
    padding: 8px;
    font-size: 16px;
}
</style>
