<script setup lang="ts">
import { computed, ref, nextTick, watch } from 'vue';
import {
    reviewedResearch,
    researchRoster,
    liveResearchRows,
} from '@/composables/planningBrief';
import type {
    ResearchDecision,
    ResearchMember,
    ResearchTask,
    DiscoveryReport,
} from '@/composables/planningBrief';
import type { RaciProposal } from '@/composables/researchRaci';
import { raciCoverage } from '@/composables/researchRaci';
import type ExampleSheet from './ExampleSheet.vue';
import LiveResearchSheet from './LiveResearchSheet.vue';
import ResearchCoverage from './ResearchCoverage.vue';
import ResearchRaci from './ResearchRaci.vue';
import ResearchTeam from './ResearchTeam.vue';
const sheet = ref<InstanceType<typeof LiveResearchSheet>>();
const limit = ref(1);
const proposals = ref<RaciProposal[]>([]);
const team = defineModel<ResearchMember[]>('team', { required: true });
watch(team, () => {
    proposals.value = [];
});
const props = defineProps<{
    leader: string;
    tasks: ResearchTask[];
    elements: InstanceType<typeof ExampleSheet>['$props']['elements'];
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
const active = ref<number>();
const rows = computed(() =>
    liveResearchRows(props.tasks, decisions.value, props.months, editing.value),
);
const cards = ref<HTMLElement[]>([]);
const notice = ref('');
function selectRow(
    i: number,
    patch?: Partial<ResearchTask>,
    scroll = !patch || !('owners' in patch),
) {
    if (editing.value && editing.value.index !== i) {
        notice.value =
            'Save or cancel changes to task ' +
            (editing.value.index + 1) +
            ' before switching.';

        return;
    }

    notice.value = '';
    active.value = i;

    if (patch && decisions.value[i]?.status !== 'rejected') {
        editing.value = {
            index: i,
            task: { ...(editing.value?.task ?? displayed(i)), ...patch },
        };
    }

    if (!scroll) {
        return;
    }

    nextTick(() => {
        const card = cards.value.find((el) => el.dataset.task === String(i));

        if (!card) {
            return;
        }

        const sticky = card.closest('section')?.querySelector('aside');
        const offset = matchMedia('(min-width:1024px)').matches
            ? 24
            : (sticky?.getBoundingClientRect().height ?? 0) + 10;
        window.scrollBy({
            top: card.getBoundingClientRect().top - offset,
            behavior: 'instant',
        });
    });
}
function displayed(i: number) {
    const decision = decisions.value[i];

    return decision?.status === 'modified' ? decision.task : props.tasks[i];
}
function decide(i: number, value?: ResearchDecision) {
    notice.value = '';
    const next = { ...decisions.value };

    if (value) {
        next[i] = value;
    } else {
        delete next[i];
    }

    active.value = i;
    decisions.value = next;
    editing.value = undefined;
}
function retainedTasks(edit?: { index: number; task: ResearchTask }) {
    return props.tasks
        .map((_, index) =>
            edit?.index === index ? edit.task : displayed(index),
        )
        .filter((_, index) => decisions.value[index]?.status !== 'rejected');
}
const assigned = computed(() => researchRoster(props.leader, retainedTasks()));
const roster = computed(() =>
    researchRoster(props.leader, retainedTasks(), team.value),
);
const report = computed(() =>
    raciCoverage(
        rows.value,
        props.leader,
        roster.value,
        limit.value,
        team.value,
    ),
);
function save() {
    if (!editing.value) {
        return;
    }

    const { index, task } = editing.value;

    const owners = Object.fromEntries(
        Object.entries(task.owners ?? {})
            .filter(([, name]) => name.trim())
            .map(([role, name]) => [
                role,
                roster.value.find(
                    (member) =>
                        member.toLowerCase() === name.trim().toLowerCase(),
                ) ?? name.trim(),
            ]),
    );
    const names = [owners.R || props.leader, owners.A || props.leader].map(
        (name) => name.toLowerCase(),
    );

    for (const name of [owners.C, owners.I]) {
        if (!name) {
            continue;
        }

        if (names.includes(name.toLowerCase())) {
            notice.value = 'Only Responsible and Accountable can share a name.';

            return;
        }

        names.push(name.toLowerCase());
    }

    const revised = retainedTasks(editing.value);

    if (researchRoster(props.leader, revised, team.value).length > 8) {
        notice.value =
            'Use up to eight people including the project leader. Choose a name from the team roster.';

        return;
    }

    if (!task.title.trim()) {
        return;
    }

    decide(index, {
        status: 'modified',
        task: {
            ...task,
            owners: Object.keys(owners).length ? owners : undefined,
            title: task.title.trim(),
        },
    });
}
</script>
<template>
    <section
        class="min-w-0 gap-5 lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(340px,32%)]"
        :inert="busy"
    >
        <LiveResearchSheet
            ref="sheet"
            :roster="roster"
            :team="team"
            :leader="leader"
            :elements="elements"
            :notice="notice"
            @select="selectRow"
            :rows="rows"
            :months="months"
            :active="editing?.index ?? active"
            :count="summary.kept.length"
        >
            <ResearchTeam
                :months="months"
                v-model="team"
                :assigned="assigned"
                :disabled="!!editing"
            />
            <ResearchCoverage
                :report="report"
                :team="team"
                :months="months"
                :rows="rows"
                @stage="(i, patch) => selectRow(i, patch, true)"
                v-model:limit="limit"
                :leader="leader"
                :editing="editing?.index"
                :pending="summary.pending"
                @inspect="(index) => sheet?.openOwners(index, 'R')"
            />
        </LiveResearchSheet>
        <div class="min-w-0 space-y-3">
            <div class="rounded-xl bg-teal-950 p-4 text-white">
                <h3 class="text-lg font-semibold">Review research tasks</h3>
                <p class="my-1">
                    Choose each task for your {{ months }}-month plan. Expand
                    the evidence to check the agent’s reasoning.
                </p>
                <p role="status" class="font-semibold text-teal-100">
                    {{ summary.accepted }} accepted ·
                    {{ summary.modified }} modified ·
                    {{ summary.rejected }} rejected ·
                    {{ summary.pending }} undecided
                </p>
            </div>
            <div v-if="!editing" class="flex flex-wrap items-center gap-2">
                <ResearchRaci
                    v-model="proposals"
                    :team="team"
                    :tasks="retainedTasks()"
                />
                <span
                    v-if="proposals.length"
                    class="text-xs text-teal-800"
                    role="status"
                    >Use Review RACI on each suggested task.</span
                >
            </div>
            <article
                v-for="(original, i) in tasks"
                :key="i"
                ref="cards"
                :data-task="i"
                :data-selected="(editing?.index ?? active) === i"
                :aria-label="'Research task ' + (i + 1)"
                class="min-w-0 scroll-mt-[40vh] rounded-xl border bg-white p-4 data-[selected=true]:ring-2 data-[selected=true]:ring-teal-600"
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
                        >Task {{ i + 1 }} · M{{ rows[i].from }}–{{
                            rows[i].to
                        }}</span
                    >
                    <span class="capitalize">{{ rows[i].objective }}</span>
                    <span v-if="rows[i].status !== 'rejected'">{{
                        rows[i].estimated_hours
                            ? rows[i].estimated_hours + ' h'
                            : 'Hours not estimated'
                    }}</span>
                    <span
                        class="rounded px-2 py-1 capitalize"
                        :class="
                            decisions[i]?.status === 'rejected'
                                ? 'bg-rose-100 text-rose-900'
                                : decisions[i]
                                  ? 'bg-teal-100 text-teal-900'
                                  : 'bg-slate-100'
                        "
                        >{{ rows[i].status }}</span
                    >
                </div>
                <div
                    class="mt-2 flex flex-wrap items-start justify-between gap-3"
                >
                    <div class="min-w-0 flex-1 basis-96 wrap-anywhere">
                        <h4
                            class="font-semibold text-teal-950"
                            :class="{
                                'line-through':
                                    decisions[i]?.status === 'rejected',
                            }"
                        >
                            {{ rows[i].title }}
                        </h4>
                        <p
                            v-if="rows[i].status !== 'rejected'"
                            class="mt-1 text-xs text-teal-800"
                        >
                            R · {{ rows[i].owners?.R || leader }} · A ·
                            {{ rows[i].owners?.A || leader }}
                            <span v-if="rows[i].owners?.C">
                                · C · {{ rows[i].owners?.C }}</span
                            ><span v-if="rows[i].owners?.I">
                                · I · {{ rows[i].owners?.I }}</span
                            >
                        </p>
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
                        <ResearchRaci
                            v-if="
                                decisions[i]?.status !== 'rejected' &&
                                proposals.some((p) => p.title === rows[i].title)
                            "
                            v-model="proposals"
                            :index="i"
                            :tasks="tasks.map((_, j) => displayed(j))"
                            :team="team"
                            @stage="(owners) => selectRow(i, { owners }, true)"
                        />
                        <button
                            v-if="!decisions[i]"
                            @click="decide(i, { status: 'accepted' })"
                        >
                            Accept
                        </button>
                        <button
                            v-if="decisions[i]?.status !== 'rejected'"
                            @click="
                                editing = {
                                    index: i,
                                    task: { ...displayed(i) },
                                }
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
                    <label class="col-span-full"
                        >Estimated person-hours<input
                            v-model.number="editing.task.estimated_hours"
                            type="number"
                            min="1"
                            max="26784"
                            placeholder="Total for this task"
                    /></label>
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
                        ><button
                            type="button"
                            @click="
                                editing = undefined;
                                notice = '';
                            "
                        >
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
                {{ summary.pending === 1 ? 'task' : 'tasks' }} to preview your
                plan.
            </p>
            <p v-else>
                {{ summary.kept.length }} tasks will appear in your plan.
                Rejected tasks are excluded.
            </p>
            <div class="flex flex-wrap gap-3">
                <p class="w-full text-sm" role="status">
                    RACI review · {{ report.defaults }} tasks using defaults ·
                    {{ report.conflicts }} conflicts ·
                    {{ report.overlaps }} people above limit
                </p>
                <button :disabled="!!editing" @click="emit('back')">
                    Revise inputs</button
                ><button
                    class="primary"
                    :disabled="
                        !summary.ready || !!editing || !!report.conflicts
                    "
                    @click="emit('preview')"
                >
                    {{ busy ? 'Building…' : 'Preview Day 0 OPPM' }}
                </button>
            </div>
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
