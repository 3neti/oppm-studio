<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { BoardDecision } from '@/components/BoardDecisions.vue';
import BoardFollowUp from '@/components/BoardFollowUp.vue';
import BoardRehearsal from '@/components/BoardRehearsal.vue';
import ExecutionExceptions from '@/components/ExecutionExceptions.vue';
import ExecutionMeasures from '@/components/ExecutionMeasures.vue';
import ExecutionMeeting from '@/components/ExecutionMeeting.vue';
import ExecutionPace from '@/components/ExecutionPace.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import ExecutionScoreboard from '@/components/ExecutionScoreboard.vue';
import LinkedBriefing from '@/components/LinkedBriefing.vue';
import PresentationControls from '@/components/PresentationControls.vue';
import type { boardBriefing } from '@/composables/boardBriefing';
import { executionExceptions } from '@/composables/executionExceptions';
import type { executionGuide } from '@/composables/executionGuide';

import {
    includeForecasts,
    projectPaces,
    storePace,
} from '@/composables/executionPace';
import {
    planScoreboard,
    storeScoreboard,
} from '@/composables/executionScoreboard';
import { trendHeadline } from '@/composables/executionTrends';
import type { PresentationHistory } from '@/composables/executionTrends';
import type { executiveChange } from '@/composables/executiveChange';
import type { linkedBriefing } from '@/composables/linkedBriefing';

export type ReviewDay = 1 | 14 | 21;
export type ReviewData = {
    metrics: { current: number; target: number }[];
    reviewDay: number;
    deadline: number;
    decision: string;
};
import { pdf } from '@/routes/studio';
const props = defineProps<{
    rehearsalOnly?: boolean;
    revision: string;
    activeDay: number;
    wig: string;
    actions: BoardDecision[];
    weeklyReviews: WeeklyReview[];
    hasDecisions: boolean;
    hasReviews: boolean;
    change: ReturnType<typeof executiveChange> | null;
    comparisonFailed: boolean;
    linked?: ReturnType<typeof linkedBriefing> | null;
    linkedFailed?: boolean;
    notes: ReturnType<typeof boardBriefing>;
    recoveryAudience?: string[];
    history: PresentationHistory | null;
    guide: ReturnType<typeof executionGuide> | null;
    reviews: Record<ReviewDay, ReviewData> | null;
}>();
const trends = defineModel<boolean>('trends', { required: true });
const comparisons = computed(
    () =>
        props.history?.charts.flatMap((chart) => {
            if (stop.value !== chart.step) {
                return [];
            }

            const prior = chart.points.at(-2),
                latest = chart.points.at(-1);

            if (!prior || !latest) {
                return [];
            }

            return [
                (chart.label || chart.title) +
                    ' · ' +
                    prior.detail +
                    ' → ' +
                    latest.detail,
            ];
        }) ?? [],
);
const step = defineModel<number>({ required: true });
const day = defineModel<ReviewDay>('day', { required: true });
const copies = [
    { key: 'board', title: 'Board', description: 'Clean OPPM' },
    {
        key: 'presenter',
        title: 'Presenter',
        description: 'Private · annotations and cue',
    },
] as const;
const printUrl = (
    download: boolean,
    copy: 'annotated' | 'board' | 'presenter' | 'pair' = 'annotated',
) =>
    pdf.url({
        query: {
            execution_map: 1,
            copy,
            revision: props.revision,
            download: download ? 1 : 0,
            ...(props.reviews ? { map_day: day.value } : {}),
        },
    });
defineEmits<{
    close: [];
    edit: [];
    review: [];
    draft: [value: { owner: string; action: string }];
    decide: [];
    summary: [];
    archive: [];
}>();

const disciplines = [
    ['WIG', 'Focus on the wildly important'],
    ['Lead measures', 'Act on the lead measures'],
    ['Scoreboard', 'Keep a compelling scoreboard'],
    ['Accountability', 'Create a cadence of accountability'],
];

// The interim target and inquiry sample are stated in the store case, not the final goal.
const checkpoint = 40;
const inquiries = 50;
const rate = (count: number) => Math.round((100 * count) / inquiries) + '%';
const scoreView = ref('Scoreboard');
defineExpose({
    showScores() {
        scoreView.value = 'Scoreboard';
    },
});
const paceRows = computed(() =>
    props.guide
        ? projectPaces(props.guide.scoreboard, props.weeklyReviews)
        : [
              storePace(
                  day.value,
                  props.reviews![day.value].metrics[2],
                  props.reviews![day.value].deadline,
                  props.reviews![14].metrics[2].current,
              ),
          ],
);
const scores = computed(() =>
    props.guide
        ? planScoreboard(props.guide.scoreboard)
        : storeScoreboard(
              props.reviews![day.value].metrics,
              day.value,
              checkpoint,
              inquiries,
          ),
);
const exceptions = computed(() => {
    const plan = props.guide?.scoreboard;
    const items = plan
        ? executionExceptions(
              scores.value,
              plan.day,
              plan.checks,
              props.weeklyReviews,
              plan.periodDays,
          )
        : executionExceptions(
              scores.value,
              day.value,
              [{ metric: 'Paid orders', period: 14, target: checkpoint }],
              [
                  {
                      cutoff: 'Day 14',
                      scoreboard: [
                          {
                              ...props.reviews![14].metrics[2],
                              label: 'Paid orders',
                              currency: false,
                          },
                      ],
                  },
              ],
          );

    return includeForecasts(items, paceRows.value);
});
const scoreSource = computed(() => {
    if (props.guide) {
        const final =
            props.guide.scoreboard.day === props.guide.scoreboard.days;

        return (
            'Expected work counts tasks due by the cutoff. ' +
            (final
                ? 'Final targets apply unless a checkpoint is set for this period.'
                : 'Only checkpoints for this period count. A dash means no benchmark.')
        );
    }

    const replies = props.reviews![day.value].metrics[1];
    const sample =
        day.value === 1
            ? `No reply sample yet. The goal is ${replies.target} same-day replies per ${inquiries} inquiries.`
            : `Days ${day.value - 6}–${day.value} · ${replies.current} of ${inquiries} inquiries received a same-day reply. Rate gaps use percentage points (pp).`;

    return (
        sample +
        ' ' +
        (day.value === 14
            ? 'Orders use the Day 14 checkpoint.'
            : 'No order checkpoint today. A dash means no observation or benchmark.')
    );
});
const lesson = computed(() => {
    if (props.guide) {
        const original = props.guide.lessons[step.value];

        if (step.value !== 2 || props.recoveryAudience) {
            return original;
        }

        const outcome = scores.value.find((row) => row.role === 'Outcome');

        return {
            ...original,
            score: outcome
                ? outcome.label +
                  ' · ' +
                  outcome.actual +
                  ' of ' +
                  outcome.target
                : 'No outcome mapped',
            detail:
                props.guide.scoreboard.day === props.guide.scoreboard.days
                    ? 'The final period has arrived. Review remaining gaps before sign-off.'
                    : 'Compare results with the plan for this cutoff. Future targets are shown separately.',
        };
    }

    const current = props.reviews![day.value];
    const [launch, replies, orders] = current.metrics;
    const opening = day.value === 1;
    const followUp = day.value === 21;
    const [, priorReplies, priorOrders] = props.reviews![14].metrics;
    const left = orders.target - orders.current;
    const days = current.deadline - day.value;
    const pace = (orders.current - priorOrders.current) / 7;
    const gap = checkpoint - orders.current;

    switch (step.value) {
        case 0:
            return {
                score: opening
                    ? `0 → ${orders.target} paid orders`
                    : `${orders.current} of ${orders.target} paid orders`,
                detail: opening
                    ? `Open by Day 7. The goal is ${orders.target} paid orders by Day ${current.deadline} within $5,000. Opening the store is the first milestone.`
                    : `${left} more orders in ${days} days means averaging ${(left / days).toFixed(2)} a day. The $5,000 ceiling still applies. Spending to date is unknown.`,
                evidence: 'Project objective · Paid orders',
                question: opening
                    ? 'What counts as a paid order?'
                    : followUp
                      ? 'Can the store reach its goal in the remaining nine days?'
                      : 'How many orders must the team win each day?',
            };
        case 1:
            return {
                score: opening
                    ? `Aim for ${rate(replies.target)}`
                    : followUp
                      ? `${rate(priorReplies.current)} → ${rate(replies.current)}`
                      : `${rate(replies.current)} vs ${rate(replies.target)}`,
                detail: opening
                    ? `Ben will track same-day replies. The target is ${replies.target} of every ${inquiries} qualified inquiries. There is no response sample yet.`
                    : followUp
                      ? `Ben covered afternoons on Days 15–21. The team answered ${replies.current} of ${inquiries} inquiries the same day, meeting the target. This alone cannot explain the change in orders.`
                      : `On Days 8–14, the team replied the same day to ${replies.current} of ${inquiries} qualified inquiries. That’s ${replies.target - replies.current} replies short of target. Nobody covers afternoons.`,
                evidence: opening
                    ? 'Task 9 · Same day / 50 · Follow-up'
                    : 'Tasks 9 and 12 · Same day / 50 · Follow-up',
                question: opening
                    ? 'How will Ben record a same-day reply?'
                    : followUp
                      ? 'What still stops customers from completing checkout?'
                      : 'Who could cover the afternoon inbox?',
            };
        case 2:
            return {
                score: opening
                    ? `${checkpoint} orders by Day 14`
                    : followUp
                      ? `About ${Math.round(orders.current + pace * days)} at this pace`
                      : `${gap} orders behind`,
                detail: opening
                    ? `The team starts at zero. Complete ${launch.target} launch tasks by Day 7, then compare paid orders with the first checkpoint. It’s too early to call a trend.`
                    : followUp
                      ? `Orders rose from ${priorOrders.current} to ${orders.current}. Last week averaged ${pace.toFixed(1)} a day. The next ${days} days need ${(left / days).toFixed(1)} a day. The estimate assumes last week’s pace continues.`
                      : `All ${launch.current} launch tasks are complete. The store has ${orders.current} paid orders against ${checkpoint} planned today. It needs ${left} more in ${days} days.`,
                evidence: opening
                    ? 'Dashboard · Progress · Decision'
                    : followUp
                      ? 'Dashboard · Progress · Forecast'
                      : 'Dashboard · Progress',
                question: opening
                    ? 'What will tell us the launch is working?'
                    : followUp
                      ? 'What could close the gap before Day 30?'
                      : 'Is completing the launch enough to reach the goal?',
            };
        default:
            return {
                score: `${followUp ? 'Report' : 'Review'} on Day ${current.reviewDay}`,
                detail: current.decision,
                evidence: opening
                    ? 'Tasks 10–11 · Risk C · Decision'
                    : followUp
                      ? 'Task 14 · Risk B · Decision'
                      : 'Tasks 12–13 · Risk A · Decision',
                question: opening
                    ? 'What numbers will Ana and Dan bring to the first review?'
                    : followUp
                      ? 'What evidence of failed payments will Ana and Cara bring back?'
                      : 'Did Ben cover the shift, and did orders improve?',
            };
    }
});
const stop = defineModel<number | null>('stop', { required: true });
const overview = ref(false);
const scoring = computed(() => step.value === 2 && stop.value === null);
watch(stop, () => (overview.value = false));
const briefing = computed(() => {
    if (props.notes) {
        return props.notes.notes;
    }

    if (props.guide) {
        return props.guide.stops;
    }

    const { metrics, deadline, reviewDay } = props.reviews![14];
    const [launch, replies, orders] = metrics;
    const remaining = orders.target - orders.current;
    const days = deadline - 14;

    return [
        {
            label: 'WIG',
            time: '0:00–0:30',
            headline: `${orders.target} paid orders by Day ${deadline}`,
            evidence: 'Project objective',
            script: 'I’m Ana Reyes. Today is Day 14. We started at zero and set a $5,000 spending limit. Our goal is to win paid orders. Opening the store was our first milestone.',
            cue: 'Has our mandate changed since the last review?',
        },
        {
            label: 'Scoreboard',
            time: '0:30–1:15',
            headline: `${checkpoint - orders.current} orders behind`,
            evidence: 'Paid orders · Progress',
            script: `We have ${orders.current} paid orders. The dashboard compares that with our final goal of ${orders.target}. The Progress line shows today’s checkpoint of ${checkpoint}. We have reached ${Math.round((100 * orders.current) / checkpoint)}% of today’s plan.`,
            cue: `Distinguish the ${checkpoint - orders.current}-order gap today from the ${remaining} orders still needed by Day ${deadline}.`,
        },
        {
            label: 'Lead measures',
            time: '1:15–1:40',
            headline: `${rate(replies.current)} vs ${rate(replies.target)}`,
            evidence: 'Task 9 · Same day / 50 · Follow-up',
            script: `On Days 8–14, we replied the same day to ${replies.current} of ${inquiries} qualified inquiries. We aimed for ${replies.target}. That leaves ${inquiries - replies.current} inquiries that missed the same-day cutoff.`,
            cue: 'Which part of the response process can we change this week?',
        },
        {
            label: 'Execution',
            time: '1:40–2:00',
            headline: `${launch.current} of ${launch.target} launch tasks complete`,
            evidence: 'Tasks 1–8 and 11 · Progress',
            script: 'We opened the store on schedule. The checkpoint review brings us to nine completed tasks overall. We’ve delivered the launch, but paid orders are behind plan.',
            cue: 'Pause so the board can compare the completed rows with the sales result.',
        },
        {
            label: 'Risks',
            time: '2:00–3:00',
            headline: 'Afternoons are uncovered',
            evidence: 'Risks A–C · Follow-up',
            script: 'Nobody covers afternoon inquiries. Cara is checking failed payments. We cannot yet say how many sales either issue cost us. Dan needs to reconcile spending before I can report how much of the $5,000 remains.',
            cue: 'If asked about more advertising, explain why the team should test whether it can answer existing inquiries first.',
        },
        {
            label: 'Accountability',
            time: '3:00–4:00',
            headline: `Review on Day ${reviewDay}`,
            evidence: 'Tasks 12–13 · Risk A · RACI · Decision',
            script: `Ben is responsible for afternoon replies on Days 15–${reviewDay}. I’m accountable. On Day ${reviewDay}, we’ll bring back the qualified inquiry count, same-day reply rate and paid orders. If replies improve but sales lag, we’ll examine checkout.`,
            cue: 'Can the team staff all seven shifts? Invite questions about coverage.',
        },
        {
            label: 'Forecast and decision',
            time: '4:00–5:00',
            headline: `${(remaining / days).toFixed(2)} orders a day needed`,
            evidence: 'Paid orders · Decision · Forecast',
            script: `We need ${remaining} orders in ${days} days. We’ve averaged ${(orders.current / 14).toFixed(2)} a day including launch preparation. I recommend testing afternoon coverage within the existing budget. Do you support that plan and a Day ${reviewDay} review?`,
            cue: 'Ask if the board wants an earlier report. Read back the decision, owner and date, or record what evidence is missing.',
        },
    ];
});
const currentStop = computed(() => {
    const index = stop.value ?? 0;
    const item = briefing.value[index];

    if (props.recoveryAudience || !trends.value || !props.history) {
        return item;
    }

    const headline = trendHeadline(props.history, index);

    if (!headline) {
        return item;
    }

    return {
        ...item,
        headline,
        cue:
            index === 5 && !props.notes
                ? 'Which commitments need a new owner or deadline?'
                : item.cue,
    };
});
</script>
<template>
    <aside
        id="execution-map"
        aria-label="Execution Map"
        class="shrink-0 overflow-y-auto border-teal-900/15 bg-[#f5faf7] p-3 text-[#123d35] max-lg:max-h-[40%] max-lg:border-t lg:border-l lg:p-5"
        :class="
            scoring ? 'lg:w-[29rem]' : overview ? 'lg:w-[28rem]' : 'lg:w-80'
        "
    >
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold">Execution Map</h2>
            <button
                aria-label="Close Execution Map"
                class="grid size-10 cursor-pointer place-items-center rounded-full hover:bg-teal-100"
                @click="$emit('close')"
            >
                <X :size="18" />
            </button>
        </div>
        <div
            v-if="!rehearsalOnly"
            role="group"
            aria-label="Execution Map mode"
            class="my-2 grid grid-cols-2 gap-1 rounded-lg bg-teal-900/10 p-1"
        >
            <button
                v-for="mode in ['Learn', 'Present']"
                :key="mode"
                :aria-pressed="mode === 'Learn' ? stop === null : stop !== null"
                class="min-h-10 flex-1 cursor-pointer rounded-md font-semibold last:col-span-2 aria-pressed:bg-teal-800 aria-pressed:text-white"
                @click="stop = mode === 'Learn' ? null : (stop ?? 0)"
            >
                {{ mode }}
            </button>
        </div>
        <div
            :class="
                scoring
                    ? 'mb-3 grid grid-cols-2 items-stretch gap-1 text-xs [&>button]:mt-0'
                    : 'contents'
            "
        >
            <button
                v-if="stop === null"
                class="w-full cursor-pointer rounded-lg border border-teal-700 p-2 font-semibold"
                @click="$emit('edit')"
            >
                Edit map
            </button>
            <button
                v-if="stop === null"
                class="mt-2 w-full cursor-pointer rounded-lg bg-teal-800 p-2 font-semibold text-white"
                @click="$emit('review')"
            >
                Weekly review
            </button>
            <button
                v-if="!rehearsalOnly && (stop === null || stop === 6)"
                class="mt-2 w-full cursor-pointer rounded-lg border border-teal-700 p-2 font-semibold"
                @click="$emit('decide')"
            >
                Board decisions
            </button>
            <button
                v-if="hasDecisions && (stop === null || stop === 6)"
                class="mt-2 w-full cursor-pointer rounded-lg bg-teal-100 p-2 font-semibold text-teal-950"
                @click="$emit('summary')"
            >
                Board meeting summary
            </button>
            <button
                v-if="hasReviews && (stop === null || stop === 6)"
                class="mt-2 w-full cursor-pointer rounded-lg bg-teal-900 p-2 font-semibold text-white"
                @click="$emit('archive')"
            >
                Board reporting archive
            </button>
        </div>
        <section
            v-if="stop === null"
            aria-label="Annotated A3 Execution Map"
            class="my-3 rounded-lg border border-teal-800/20 bg-white p-3 text-xs"
        >
            <h3 class="font-bold">
                A3 review copies · {{ guide?.cutoff ?? 'Day ' + day }}
            </h3>
            <div
                v-for="item in copies"
                :key="item.key"
                class="my-2 rounded-lg border border-teal-900/15 p-2"
            >
                <strong class="text-sm">{{ item.title }}</strong>
                <p class="mb-2 text-slate-600">{{ item.description }}</p>
                <div class="grid grid-cols-2 gap-2 text-center font-semibold">
                    <a
                        :href="printUrl(false, item.key)"
                        :aria-label="'Preview ' + item.title + ' PDF'"
                        target="_blank"
                        rel="noopener"
                        class="rounded-md border border-teal-800 py-2"
                        >Preview ↗</a
                    >
                    <a
                        :href="printUrl(true, item.key)"
                        :aria-label="'Download ' + item.title + ' PDF'"
                        class="rounded-md bg-teal-800 py-2 text-white"
                        >Download</a
                    >
                </div>
            </div>
            <a
                :href="printUrl(true, 'pair')"
                class="block rounded-lg bg-teal-950 px-2 py-3 text-center font-semibold text-white"
                >Download both (.zip)</a
            >
            <p class="my-2 text-amber-900">
                The ZIP includes private cues. Share only the board PDF with
                attendees.
            </p>
            <details class="border-t border-teal-900/15 pt-2">
                <summary class="cursor-pointer font-semibold">
                    Annotated map without cues
                </summary>
                <div class="mt-2 flex justify-between underline">
                    <a :href="printUrl(false)" target="_blank" rel="noopener"
                        >Preview A3 ↗</a
                    >
                    <a :href="printUrl(true)">Download A3</a>
                </div>
            </details>
        </section>
        <template v-if="stop !== null">
            <PresentationControls
                :project="guide?.project ?? 'The First 100 Orders'"
                :cutoff="guide?.cutoff ?? 'Day 14 simulation'"
                :step="stop"
                :total="briefing.length"
                :label="currentStop.label"
                :headline="currentStop.headline"
                :movement="
                    [
                        stop === 0 && change?.audience
                            ? change.period + ' · ' + change.audience
                            : '',
                        recoveryAudience?.[stop],
                        linked?.audience[stop],
                    ]
                        .filter(Boolean)
                        .join(' ')
                "
                @navigate="stop = $event"
                ><slot
            /></PresentationControls>
            <BoardRehearsal
                :steps="briefing"
                :step="stop"
                @navigate="
                    stop = $event;
                    overview = false;
                "
            />
            <p class="mb-3 text-xs font-semibold text-teal-800">
                {{ guide?.cutoff ?? 'Day 14 simulation' }} · Five-minute board
                report
            </p>
            <div
                role="group"
                aria-label="Presentation steps"
                class="grid grid-cols-7 gap-1"
            >
                <button
                    v-for="(item, i) in briefing"
                    :key="item.label"
                    :aria-label="i + 1 + ' · ' + item.label"
                    :title="item.label"
                    :aria-pressed="stop === i"
                    class="min-h-10 cursor-pointer rounded-md border border-teal-900/20 bg-white font-semibold hover:bg-teal-50 aria-pressed:bg-teal-800 aria-pressed:text-white"
                    @click="stop = i"
                >
                    {{ i + 1 }}
                </button>
            </div>
            <button
                v-if="history"
                class="mt-2 w-full cursor-pointer rounded-lg border border-teal-700 p-2 font-semibold"
                :aria-pressed="trends"
                @click="trends = !trends"
            >
                {{ trends ? 'Hide trends' : 'Show trends' }}
            </button>
            <button
                v-if="notes || linked"
                class="mt-2 flex w-full cursor-pointer justify-between rounded-lg bg-teal-900 p-2 text-sm font-semibold text-white"
                :aria-expanded="overview"
                @click="overview = !overview"
            >
                <span>{{ overview ? 'Back to script' : 'Board briefing' }}</span
                ><span class="font-normal text-teal-100">Private</span>
            </button>
            <p v-if="linkedFailed" role="alert" class="my-2 text-amber-900">
                Child report unavailable. This briefing covers the parent only.
            </p>
            <p v-if="comparisonFailed" role="status" class="my-2 text-xs">
                Saved meeting comparison unavailable.
            </p>
            <p
                v-if="notes?.stale"
                class="mt-2 rounded-lg bg-amber-100 p-2 text-xs text-amber-950"
            >
                Live plan differs from the latest snapshot. Charts show saved
                reviews.
            </p>
            <section
                v-if="overview && (notes || linked)"
                aria-label="Private board briefing"
                class="mt-3 space-y-2 text-sm leading-normal"
            >
                <template v-if="notes">
                    <p class="text-xs font-bold text-teal-700">
                        {{
                            recoveryAudience ? 'Engineering reports' : 'Reviews'
                        }}
                        · {{ notes.recorded }}
                    </p>
                    <div>
                        <strong>Opening</strong>
                        <p>{{ notes.takeaway }}</p>
                        <p
                            v-if="change"
                            class="mt-2 rounded-lg bg-teal-100 p-2"
                        >
                            {{ change.script }}
                        </p>
                    </div>
                    <div>
                        <template v-if="recoveryAudience"
                            ><strong>Approved recovery</strong>
                            <p>{{ notes.notes[2].script }}</p></template
                        >
                        <strong>Delivery</strong>
                        <p>{{ notes.notes[3].script }}</p>
                    </div>
                    <div>
                        <strong>Risk review</strong>
                        <p>{{ notes.notes[4].script }}</p>
                        <p>{{ notes.owners }}</p>
                    </div>
                    <div v-if="notes.missed.length">
                        <strong>Follow up</strong>
                        <p v-for="(line, i) in notes.missed" :key="i">
                            {{ line }}
                        </p>
                    </div>
                    <BoardFollowUp
                        v-if="notes?.followUp"
                        :summary="notes.followUp"
                        expanded
                    />
                </template>
                <template v-else>
                    <p class="text-xs font-bold text-teal-700">
                        Current parent plan · {{ guide?.cutoff }}
                    </p>
                    <strong>Parent goal · {{ wig }}</strong>
                    <p>Task grid · {{ briefing[3].script }}</p>
                </template>
                <p
                    v-if="linked?.warning"
                    class="rounded-lg bg-amber-100 p-2 text-sm text-amber-950"
                >
                    {{ linked.warning }}
                </p>
                <LinkedBriefing v-if="linked" :brief="linked" />
                <template v-if="notes">
                    <div class="rounded-lg bg-teal-100 p-3">
                        <strong>{{
                            notes.original === notes.decision
                                ? 'Board question'
                                : 'Suggested board question'
                        }}</strong>
                        <p>{{ notes.decision }}</p>
                    </div>
                    <div
                        v-if="
                            notes.original && notes.original !== notes.decision
                        "
                    >
                        <strong>Original question</strong>
                        <p>{{ notes.original }}</p>
                    </div>
                </template>
                <p v-else class="rounded-lg bg-teal-100 p-3">
                    {{ briefing[6].script }}
                </p>
            </section>
            <section v-else aria-live="polite" aria-atomic="true" class="mt-4">
                <div
                    class="flex justify-between text-xs font-semibold tracking-wide text-teal-800"
                >
                    <span>STEP {{ stop + 1 }} OF {{ briefing.length }}</span
                    ><span>{{ currentStop.time }}</span>
                </div>
                <h3 class="mt-3 font-bold">{{ currentStop.label }}</h3>
                <p class="my-2 font-serif text-2xl tracking-tight lg:text-3xl">
                    {{ currentStop.headline }}
                </p>
                <p class="mb-3 text-xs font-semibold text-teal-800">
                    {{ currentStop.evidence }}
                </p>
                <BoardFollowUp
                    v-if="stop === 6 && notes?.followUp"
                    :summary="notes.followUp"
                />
                <p class="text-sm leading-relaxed">
                    “{{ currentStop.script }}”
                </p>
                <p
                    v-if="linked?.audience[stop]"
                    class="mt-2 rounded-lg bg-teal-100 p-2 text-sm font-semibold"
                >
                    {{ linked.audience[stop] }}
                </p>
                <section
                    v-if="
                        change &&
                        (stop === 0 ||
                            (stop === 5 && change.accountability.length))
                    "
                    aria-label="Executive changes"
                    class="my-3 rounded-lg bg-teal-100 p-3 text-sm"
                >
                    <strong>{{
                        stop === 0 ? 'Since the last review' : 'Board follow-up'
                    }}</strong>
                    <p class="mb-2 text-xs">{{ change.period }}</p>
                    <p v-if="stop === 0">{{ change.script }}</p>
                    <template v-else
                        ><p
                            v-for="(line, i) in change.accountability"
                            :key="i"
                            class="mt-2"
                        >
                            {{ line }}
                        </p></template
                    >
                </section>
                <div
                    v-if="notes && stop === 5"
                    class="mt-3 text-sm text-teal-800"
                >
                    <p
                        v-for="(line, i) in notes.missed"
                        :key="i"
                        class="mb-2 font-semibold"
                    >
                        {{ line }}
                    </p>
                    <p>{{ notes.owners }}</p>
                </div>
                <div
                    v-else-if="comparisons.length"
                    class="mt-3 text-sm text-teal-800"
                >
                    <strong>Last two reviews</strong>
                    <p v-for="line in comparisons" :key="line">{{ line }}</p>
                </div>
                <p class="mt-3 rounded-lg bg-[#deeee7] p-3">
                    <strong
                        class="mb-1 block text-xs tracking-wide text-teal-800 uppercase"
                        >Presenter cue</strong
                    >{{ currentStop.cue }}
                </p>
            </section>
            <div class="sticky bottom-0 mt-3 flex gap-2 bg-[#f5faf7] py-2">
                <button
                    :disabled="stop === 0"
                    class="min-h-11 flex-1 cursor-pointer rounded-lg border border-teal-900/20 font-semibold disabled:opacity-40"
                    @click="stop--"
                >
                    Back
                </button>
                <button
                    class="min-h-11 flex-1 cursor-pointer rounded-lg bg-teal-800 font-semibold text-white hover:bg-teal-900"
                    @click="
                        stop === briefing.length - 1 && rehearsalOnly
                            ? $emit('close')
                            : (stop =
                                  stop === briefing.length - 1
                                      ? null
                                      : stop + 1)
                    "
                >
                    {{ stop === briefing.length - 1 ? 'Finish' : 'Next' }}
                </button>
            </div>
        </template>
        <template v-else>
            <p class="text-xs text-teal-800">
                Learn ·
                {{ guide?.project ?? 'The First 100 Orders · Simulation' }}
            </p>
            <details
                v-if="guide"
                class="my-3 rounded-xl border border-teal-900/15 bg-white text-sm"
            >
                <summary class="cursor-pointer p-3 font-bold">
                    Execution Health
                    <span
                        class="mt-1 block rounded-md px-2 py-1"
                        :class="
                            {
                                red: 'bg-red-100 text-red-900',
                                amber: 'bg-amber-100 text-amber-950',
                                gray: 'bg-slate-100 text-slate-800',
                                green: 'bg-emerald-100 text-emerald-900',
                                blue: 'bg-sky-100 text-sky-900',
                            }[guide.health.tone]
                        "
                        >{{ guide.health.label }} · {{ guide.cutoff }}</span
                    >
                </summary>
                <button
                    v-for="(row, i) in guide.health.rows"
                    :key="row.label"
                    type="button"
                    class="block w-full cursor-pointer border-t border-teal-900/10 px-3 py-2 text-left hover:bg-teal-50"
                    :class="{ 'bg-teal-50': step === i }"
                    @click="step = i"
                >
                    <strong class="text-xs text-teal-800"
                        >{{ row.label }} ↗</strong
                    >
                    <span v-for="line in row.lines" :key="line" class="block">{{
                        line
                    }}</span>
                </button>
                <p class="px-3 pb-3 text-xs text-teal-800">
                    Select a section to highlight its evidence. Targets use
                    current totals. Time left alone cannot predict delivery.
                </p>
            </details>
            <div
                role="group"
                v-if="!guide"
                aria-label="Review day"
                class="mt-3 grid grid-cols-3 gap-1 rounded-lg bg-teal-900/10 p-1"
            >
                <button
                    v-for="date in [1, 14, 21] as const"
                    :key="date"
                    :aria-pressed="date === day"
                    class="min-h-10 cursor-pointer rounded-md font-semibold hover:bg-white/60 aria-pressed:bg-white aria-pressed:text-teal-900 aria-pressed:shadow-sm"
                    @click="day = date"
                >
                    Day {{ date }}
                </button>
            </div>
            <div
                role="group"
                aria-label="Four disciplines"
                class="my-3 grid grid-cols-2 gap-1"
                :class="scoring ? 'text-sm' : 'sm:grid-cols-4 lg:grid-cols-1'"
            >
                <button
                    v-for="([label], i) in disciplines"
                    :key="label"
                    :aria-pressed="step === i"
                    class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg px-2 text-left font-semibold hover:bg-teal-100 aria-pressed:bg-teal-800 aria-pressed:text-white"
                    @click="step = i"
                >
                    <span
                        class="grid size-6 shrink-0 place-items-center rounded-full border border-current text-xs"
                        >{{ i + 1 }}</span
                    >{{ label }}
                </button>
            </div>
            <section
                aria-live="polite"
                aria-atomic="true"
                class="border-t border-teal-900/20 pt-3"
            >
                <h3 class="font-semibold text-teal-800">
                    <span class="sr-only"
                        >{{ guide?.cutoff ?? `Day ${day}` }} ·
                    </span>
                    {{ disciplines[step][1] }}
                </h3>
                <div
                    v-if="scoring"
                    role="group"
                    aria-label="Scoreboard view"
                    class="my-2 grid grid-cols-2 gap-1 rounded-lg bg-teal-900/10 p-1 text-sm"
                >
                    <button
                        v-for="item in [
                            'Scoreboard',
                            'Measures',
                            'Exceptions',
                            'Pace & recovery',
                            'Weekly meeting',
                        ]"
                        :key="item"
                        type="button"
                        class="min-h-10 flex-1 cursor-pointer rounded-md font-semibold last:col-span-2 aria-pressed:bg-teal-800 aria-pressed:text-white"
                        :aria-pressed="scoreView === item"
                        @click="scoreView = item"
                    >
                        {{ item }}
                    </button>
                </div>
                <ExecutionPace
                    v-if="scoring && scoreView === 'Pace & recovery'"
                    :key="guide?.cutoff ?? day"
                    :rows="paceRows"
                />
                <ExecutionMeeting
                    v-else-if="scoring && scoreView === 'Weekly meeting'"
                    :key="guide?.cutoff ?? day"
                    :rows="scores"
                    :source="scoreSource"
                    :items="exceptions"
                    :cutoff="guide?.cutoff ?? 'Day ' + day"
                    :wig="
                        guide
                            ? wig
                            : 'Reach ' +
                              reviews![day].metrics[2].target +
                              ' paid orders by Day ' +
                              reviews![day].deadline +
                              ' within $5,000.'
                    "
                    :last="
                        guide || activeDay === day
                            ? weeklyReviews.at(-1)
                            : undefined
                    "
                    :actions="
                        guide || activeDay === day
                            ? actions.filter((a) => !a.closedOn)
                            : []
                    "
                    :active="!!guide || activeDay === day"
                    :store-day="guide ? undefined : day"
                    :decision="reviews?.[day].decision"
                    @draft="$emit('draft', $event)"
                />
                <ExecutionExceptions
                    v-else-if="scoring && scoreView === 'Exceptions'"
                    :items="exceptions"
                    :cutoff="guide?.cutoff ?? 'Day ' + day"
                />
                <ExecutionMeasures
                    v-else-if="scoring && scoreView === 'Measures'"
                    :rows="scores"
                    :source="scoreSource"
                    :cutoff="guide?.cutoff ?? 'Day ' + day"
                />
                <template v-else>
                    <p
                        class="my-2 font-serif text-2xl tracking-tight lg:text-3xl"
                    >
                        {{ lesson.score }}
                    </p>
                    <ExecutionScoreboard
                        v-if="scoring"
                        :rows="scores"
                        :cutoff="
                            guide?.cutoff ??
                            'Day ' + day + ' of ' + reviews![day].deadline
                        "
                        :source="scoreSource"
                    />
                    <p class="text-sm leading-relaxed">{{ lesson.detail }}</p>
                    <p class="my-3 text-xs font-semibold text-teal-800">
                        {{ lesson.evidence }}
                    </p>
                    <p class="rounded-lg bg-[#deeee7] p-3 font-semibold">
                        {{ lesson.question }}
                    </p>
                </template>
            </section>
        </template>
        <p class="mt-4 text-xs text-slate-600">
            Inspired by FranklinCovey’s The 4 Disciplines of Execution. An
            independent OPPM Studio guide.
        </p>
    </aside>
</template>
