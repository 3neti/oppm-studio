<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import type { BoardDecision } from '@/components/BoardDecisions.vue';
import type { Escalation } from '@/components/CorrectiveAction.vue';
import ExecutionTrends from '@/components/ExecutionTrends.vue';
import type { Recovery } from '@/components/RecoveryPlan.vue';
import WeeklyMeetingSummary from '@/components/WeeklyMeetingSummary.vue';
import type { ExecutionMapping } from '@/composables/executionGuide';
import type { GridData } from '@/composables/useGridInspection';
import type { MeetingContext } from '@/composables/weeklyMeeting';
import { recordReview } from '@/routes/studio';

type Metric = GridData['dashboard'][number];
type Commitment = { owner: string; action: string };
export type WeeklyReview = {
    meeting?: MeetingContext;
    date: string;
    next: string;
    cutoff: string;
    wig: string;
    scoreboard: Metric[];
    results: string[];
    snapshotOrigin?: 'Captured' | 'Reconstructed';
    escalationResults?: Record<string, string>;
    decisionResults?: Record<string, string>;
    commitments: Commitment[];
};
const props = defineProps<{
    history: WeeklyReview[];
    recoveries: Recovery[];
    escalations: Escalation[];
    decisions: BoardDecision[];
    mapping: ExecutionMapping | null;
    revision: string;
    dashboard: Metric[];
    wig: string;
    cutoff: string;
    owners: string[];
}>();
const emit = defineEmits<{ close: [] }>();
const trends = ref(false);
const summary = ref(false);
const index = ref(props.history.length);
const saved = computed(() => props.history[index.value]);
const showReview = computed(
    () => !trends.value && !(saved.value && summary.value),
);
const previous = computed(() => props.history[index.value - 1]);
function plusWeek(date: string) {
    const day = new Date(date + 'T00:00:00Z');

    if (!Number.isFinite(day.getTime())) {
        return '';
    }

    day.setUTCDate(day.getUTCDate() + 7);

    return day.toISOString().slice(0, 10);
}
const now = new Date();
const today = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
    .toISOString()
    .slice(0, 10);
const pending = props.escalations.filter((e) => e.action && !e.closedOn);
const date = pending.reduce(
    (latest, e) => (latest > e.date ? latest : e.date),
    previous.value?.next ?? today,
);
const blank = () => ({ owner: '', action: '' });
const form = useForm({
    revision: props.revision,
    date,
    next: plusWeek(date),
    escalationResults: {} as Record<string, string>,
    decisionResults: {} as Record<string, string>,
    results: previous.value?.commitments.map(() => '') ?? [],
    commitments:
        previous.value || pending.length ? ([] as Commitment[]) : [blank()],
});
const carried = computed(
    () => form.results.filter((r) => r === 'Carry forward').length,
);
function amount(m: Metric, value: number) {
    return (
        (m.currency
            ? !m.currency_code || m.currency_code === 'USD'
                ? '$'
                : m.currency_code + ' '
            : '') + value.toLocaleString('en-US')
    );
}
function change(m: Metric) {
    const before = previous.value?.scoreboard.find(
        (b) =>
            b.label === m.label &&
            b.currency === m.currency &&
            (b.currency_code ?? 'USD') === (m.currency_code ?? 'USD'),
    );

    if (!before) {
        return '—';
    }

    const delta = m.current - before.current;

    return (delta > 0 ? '+' : '') + amount(m, delta);
}
const actions = computed(() =>
    props.decisions.filter((item) =>
        saved.value
            ? saved.value.decisionResults?.[item.id]
            : !item.closedOn && item.date <= form.date,
    ),
);
const requests = computed(() =>
    props.escalations.filter((e) =>
        saved.value
            ? saved.value.escalationResults?.[e.id]
            : e.action && !e.closedOn && e.date <= form.date,
    ),
);
function save() {
    form.transform((data) => ({
        ...data,
        escalationResults: Object.fromEntries(
            requests.value.map((e) => [e.id, data.escalationResults[e.id]]),
        ),
        decisionResults: Object.fromEntries(
            actions.value.map((item) => [
                item.id,
                data.decisionResults[item.id],
            ]),
        ),
    })).post(recordReview.url(), {
        preserveScroll: true,
        onSuccess: () => {
            index.value = props.history.length - 1;
            const latest = props.history[index.value];
            form.defaults({
                revision: props.revision,
                date: latest.next,
                next: plusWeek(latest.next),
                escalationResults: {},
                decisionResults: {},
                results: latest.commitments.map(() => ''),
                commitments: [],
            });
            form.reset();
            form.clearErrors();
        },
    });
}
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved review changes?'))
    );
}
function propose(value: Commitment) {
    form.commitments = [{ ...value }];
}
defineExpose({ canClose, index, trends, propose });
</script>
<template>
    <aside
        id="execution-map"
        aria-label="Weekly execution review"
        class="shrink-0 overflow-auto border-l border-teal-900/15 bg-[#f5faf7] p-4 text-sm text-[#123d35] max-lg:max-h-[48%] lg:w-[25rem]"
    >
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold">Weekly review</h2>
            <button
                class="underline"
                :disabled="form.processing"
                @click="canClose() && emit('close')"
            >
                Back to map
            </button>
        </div>
        <div class="mt-3 flex gap-1 rounded-lg bg-teal-900/10 p-1">
            <button
                type="button"
                class="flex-1 rounded-md p-2 font-semibold aria-pressed:bg-teal-800 aria-pressed:text-white"
                :aria-pressed="!trends"
                @click="trends = false"
            >
                Review
            </button>
            <button
                type="button"
                class="flex-1 rounded-md p-2 font-semibold aria-pressed:bg-teal-800 aria-pressed:text-white"
                :aria-pressed="trends"
                :disabled="form.processing"
                @click="trends = true"
            >
                Trends
            </button>
        </div>
        <ExecutionTrends
            v-if="trends"
            :history="history"
            :initial="index"
            :dashboard="dashboard"
            :mapping="mapping"
            @open="
                index = $event;
                trends = false;
            "
        />
        <select
            v-if="!trends && history.length"
            v-model="index"
            aria-label="Review history"
            class="mt-3"
            :disabled="form.processing"
            @change="summary = false"
        >
            <option :value="history.length">New review</option>
            <option v-for="(r, i) in history" :key="r.date" :value="i">
                Saved · {{ r.date }} · {{ r.cutoff }}
            </option>
        </select>
        <p
            v-if="!trends && saved"
            class="mt-2 rounded-lg bg-teal-100 p-2 font-semibold"
            role="status"
        >
            Snapshot saved · The sheet shows the live plan.
        </p>
        <button
            v-if="saved && !trends"
            type="button"
            class="mt-3 w-full rounded-lg bg-teal-800 p-2 font-semibold text-white"
            :aria-expanded="summary"
            @click="summary = !summary"
        >
            {{ summary ? 'Back to review' : 'Weekly meeting summary' }}
        </button>
        <WeeklyMeetingSummary
            v-if="saved && summary && !trends"
            :key="saved.date"
            :review="saved"
            :revision="revision"
            :earlier="history.slice(0, index)"
        />
        <p v-if="showReview" class="mt-3 text-xs font-bold text-teal-800">
            {{ saved?.cutoff ?? cutoff }} · WIG
        </p>
        <p v-if="showReview" class="mt-1">{{ saved?.wig ?? wig }}</p>
        <form v-if="showReview" @submit.prevent="save">
            <div v-if="!saved" class="mt-3 grid grid-cols-2 gap-2">
                <label
                    >Review date<input
                        v-model="form.date"
                        required
                        type="date"
                        @change="form.next = plusWeek(form.date)"
                /></label>
                <label
                    >Next review<input
                        v-model="form.next"
                        required
                        type="date"
                        :min="form.date"
                /></label>
            </div>
            <section>
                <h3>{{ saved ? 'Saved' : 'Live' }} scoreboard</h3>
                <table class="w-full text-right text-xs tabular-nums">
                    <thead>
                        <tr>
                            <th class="text-left">Measure</th>
                            <th>Current</th>
                            <th>Target</th>
                            <th v-if="previous">Change</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="m in saved?.scoreboard ?? dashboard"
                            :key="m.label"
                            class="border-t border-teal-900/10"
                        >
                            <td class="py-2 text-left">{{ m.label }}</td>
                            <td class="font-bold">
                                {{ amount(m, m.current) }}
                            </td>
                            <td>{{ amount(m, m.target) }}</td>
                            <td v-if="previous">{{ change(m) }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="previous" class="text-xs">
                    Change since {{ previous.date }} · — means no matching
                    measure.
                </p>
            </section>
            <section v-if="requests.length" aria-label="Corrective actions">
                <h3>Corrective actions</h3>
                <article
                    v-for="item in requests"
                    :key="item.id"
                    class="mb-3 border-t border-teal-900/10 pt-2 wrap-anywhere"
                >
                    <p class="text-xs text-teal-800">
                        Acknowledged by {{ item.by }} · {{ item.date }}
                    </p>
                    <p class="my-1 font-semibold">{{ item.title }}</p>
                    <p>{{ item.action }}</p>
                    <template v-if="!saved"
                        ><div
                            v-for="thread in recoveries.filter(
                                (t) => t.id === item.id && t.history.length,
                            )"
                            :key="thread.id"
                            class="my-2 rounded-lg bg-teal-50 p-2 text-xs"
                        >
                            <strong>Recovery plan · {{ thread.status }}</strong>
                            <p v-if="thread.history.at(-1)?.evidence">
                                {{ thread.history.at(-1)?.evidence }} ·
                                {{ thread.history.at(-1)?.reference }}
                            </p>
                            <p v-else-if="thread.history.at(-1)?.feedback">
                                {{ thread.history.at(-1)?.feedback }}
                            </p>
                            <p v-else>
                                {{
                                    thread.history.filter((e) => e.plan).at(-1)
                                        ?.plan
                                }}
                                · Proposed finish
                                {{
                                    thread.history
                                        .filter((e) => e.finish)
                                        .at(-1)?.finish
                                }}
                            </p>
                        </div></template
                    >
                    <p class="mt-1 text-xs font-semibold">
                        {{ item.owner }} · Due {{ item.due }}
                        <span
                            v-if="
                                item.due &&
                                item.due < (saved?.date ?? form.date)
                            "
                            class="text-red-800"
                            >· Past due</span
                        >
                    </p>
                    <strong v-if="saved">{{
                        saved.escalationResults?.[item.id]
                    }}</strong>
                    <select
                        v-else
                        required
                        v-model="form.escalationResults[item.id]"
                        :aria-label="'Corrective action · ' + item.title"
                    >
                        <option disabled :value="undefined">
                            Choose action result
                        </option>
                        <option v-if="!item.requiresEvidence">Done</option>
                        <option>Carry forward</option>
                    </select>
                    <p
                        v-if="!saved && item.requiresEvidence"
                        class="mt-2 text-xs text-teal-800"
                    >
                        Carry forward until the parent reviews the evidence and
                        closes the action in Recovery plans.
                    </p>
                </article>
            </section>
            <section v-if="actions.length">
                <h3>Board follow-up</h3>
                <article
                    v-for="(item, i) in actions"
                    :key="item.id"
                    class="mb-3 border-t border-teal-900/10 pt-2 wrap-anywhere"
                >
                    <p class="text-xs font-bold">
                        {{ item.outcome }} · {{ item.date }}
                    </p>
                    <p class="my-1 font-semibold">{{ item.decision }}</p>
                    <p>{{ item.action }}</p>
                    <p class="mt-1 text-xs font-semibold">
                        {{ item.owner }} · Due {{ item.due
                        }}<span
                            v-if="!saved && item.due < form.date"
                            class="text-red-800"
                        >
                            · Past due</span
                        >
                    </p>
                    <strong v-if="saved">{{
                        saved.decisionResults?.[item.id]
                    }}</strong>
                    <select
                        v-else
                        v-model="form.decisionResults[item.id]"
                        required
                        :aria-label="
                            'Board action ' + (i + 1) + ' · ' + item.owner
                        "
                    >
                        <option disabled :value="undefined">
                            Choose action result
                        </option>
                        <option>Done</option>
                        <option>Carry forward</option>
                    </select>
                </article>
                <p class="text-xs">
                    Board actions are tracked separately from weekly commitment
                    reliability.
                </p>
            </section>
            <section v-if="previous?.commitments.length">
                <h3>Last commitments · due {{ previous.next }}</h3>
                <div
                    v-for="(item, i) in previous.commitments"
                    :key="i"
                    class="mb-2"
                >
                    <strong>{{ item.owner }}</strong> · {{ item.action }}
                    <p v-if="saved" class="font-semibold text-teal-800">
                        {{ saved.results[i] }}
                    </p>
                    <select
                        v-else
                        v-model="form.results[i]"
                        required
                        :aria-label="'Result for ' + item.owner + ' ' + (i + 1)"
                    >
                        <option disabled value="">Choose result</option>
                        <option>Done</option>
                        <option>Missed</option>
                        <option>Carry forward</option>
                    </select>
                </div>
            </section>
            <section v-if="saved">
                <h3>Commitments due {{ saved.next }}</h3>
                <p v-for="(c, i) in saved.commitments" :key="i" class="mb-2">
                    <strong>{{ c.owner }}</strong> · {{ c.action }}
                </p>
                <p v-if="!saved.commitments.length">No new commitments.</p>
            </section>
            <section v-else>
                <h3>By the next review</h3>
                <p v-if="carried">
                    {{ carried }} carried forward with the same owner.
                </p>
                <datalist id="review-owners">
                    <option
                        v-for="owner in owners"
                        :key="owner"
                        :value="owner"
                    />
                </datalist>
                <div
                    v-for="(c, i) in form.commitments"
                    :key="i"
                    class="mb-3 rounded-lg border border-teal-900/15 bg-white p-2"
                >
                    <div class="flex items-center gap-3">
                        <input
                            v-model="c.owner"
                            list="review-owners"
                            maxlength="60"
                            required
                            placeholder="Owner"
                            :aria-label="'Owner ' + (i + 1)"
                        /><button
                            type="button"
                            class="text-xs underline"
                            @click="form.commitments.splice(i, 1)"
                        >
                            Remove
                        </button>
                    </div>
                    <textarea
                        v-model="c.action"
                        required
                        rows="2"
                        maxlength="160"
                        placeholder="What will you deliver?"
                        :aria-label="'Commitment ' + (i + 1)"
                    />
                </div>
                <button
                    type="button"
                    class="font-semibold underline"
                    :disabled="form.commitments.length + carried >= 6"
                    @click="form.commitments.push(blank())"
                >
                    Add commitment
                </button>
                <p v-if="form.hasErrors" class="mt-2 text-red-800" role="alert">
                    {{ Object.values(form.errors)[0] }}
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="mt-4 w-full rounded-lg bg-teal-800 p-3 font-bold text-white"
                >
                    Save review and snapshot
                </button>
                <p class="mt-2 text-xs">
                    Saved with this plan and included in Studio YAML exports.
                </p>
            </section>
        </form>
    </aside>
</template>
<style scoped>
section {
    margin-top: 14px;
    background: white;
    border: 1px solid #d2e4de;
    border-radius: 12px;
    padding: 12px;
}
h3 {
    font-weight: 700;
    margin-bottom: 8px;
}
input,
select,
textarea {
    display: block;
    width: 100%;
    min-width: 0;
    margin-top: 4px;
    background: white;
    border: 1px solid #91aba4;
    border-radius: 6px;
    padding: 7px;
}
button:enabled {
    cursor: pointer;
}
</style>
