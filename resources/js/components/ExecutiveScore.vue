<script setup lang="ts">
import { computed } from 'vue';
import type { BoardDecision } from '@/components/BoardDecisions.vue';
import type { ReviewData, ReviewDay } from '@/components/ExecutionMap.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import type { executionGuide } from '@/composables/executionGuide';
import { pace, storePace, projectPaces } from '@/composables/executionPace';
import {
    planScoreboard,
    storeScoreboard,
} from '@/composables/executionScoreboard';
import { executiveScore } from '@/composables/executiveScore';

const props = defineProps<{
    plan?: ReturnType<typeof executionGuide>['scoreboard'];
    reviews: Record<ReviewDay, ReviewData> | null;
    day: ReviewDay;
    actions: BoardDecision[];
    history: WeeklyReview[];
    progress?: string;
    disabled: boolean;
}>();
defineEmits<{ details: [] }>();
const view = computed(() => {
    const { plan, day, reviews } = props;
    const store = reviews?.[day];

    if (!plan && !store) {
        return null;
    }

    const rows = plan
        ? planScoreboard(plan)
        : storeScoreboard(store!.metrics, day, 40, 50);
    const input = plan
        ? projectPaces(plan, props.history).find(
              (r) => r.label === plan.outcome && !r.work,
          )
        : storePace(
              day,
              store!.metrics[2],
              store!.deadline,
              reviews![14].metrics[2].current,
          );
    const cutoff = plan?.day ?? day;
    const end = plan?.days ?? store!.deadline;
    const unit = plan && plan.periodDays > 1 ? 'Period' : 'Day';
    const projected = input && cutoff < end ? pace(input).projected : null;
    const result = executiveScore(
        rows,
        projected,
        cutoff >= end,
        plan ? props.actions : [],
    );
    const { goal, lead, open, misses } = result;

    if (!goal) {
        return null;
    }

    const gap =
        goal.gap !== null && goal.gap < 0
            ? goal.variance + ' vs ' + goal.expected + ' expected'
            : null;
    const context =
        gap ??
        (projected !== null
            ? 'Projected ' + Math.round(projected) + ' by ' + unit + ' ' + end
            : cutoff >= end
              ? goal.verdict === 'On target'
                  ? 'Target reached'
                  : 'Final cutoff'
              : store && day === 1
                ? 'First check · Day 14'
                : 'No forecast yet');
    const issue = lead ?? misses.find((r) => r !== goal);
    const detail =
        issue?.reading == null
            ? 'Awaiting evidence'
            : issue.gap === null
              ? 'No checkpoint'
              : issue.gap === 0
                ? 'On target'
                : issue.variance + ' vs expected';
    const last = props.history.at(-1);
    const commitment = last?.commitments[0];
    const owner = open ?? commitment;
    const action =
        store?.decision ??
        (open && props.progress?.includes(open.owner)
            ? props.progress
            : null) ??
        (owner
            ? owner.action
            : 'Choose an owner and a deliverable at the weekly review.');
    const due = open?.due ?? last?.next;

    return {
        ...result,
        goal,
        issue,
        detail,
        action,
        context,
        unit,
        cutoff,
        end,
        owner: owner?.owner,
        due,
    };
});
</script>
<template>
    <section
        v-if="view"
        aria-label="Executive scoreboard"
        aria-live="polite"
        class="grid max-h-[26dvh] shrink-0 grid-cols-2 overflow-auto border-b border-slate-200 bg-white text-xs text-slate-800 tabular-nums lg:grid-cols-[1fr_1.35fr_1.2fr_2fr]"
    >
        <button
            type="button"
            :disabled="disabled"
            class="flex cursor-pointer flex-col justify-center gap-1 bg-teal-950 px-4 py-3 text-left text-white hover:bg-teal-900 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white"
            aria-label="Open detailed scoreboard"
            @click="$emit('details')"
        >
            <span class="font-semibold text-teal-100"
                >{{ view.unit }} {{ view.cutoff }} of {{ view.end }} · Details
                ↗</span
            >
            <strong class="flex items-center gap-2 text-lg leading-tight"
                ><span
                    class="size-2.5 rounded-full"
                    :class="
                        {
                            red: 'bg-rose-400',
                            amber: 'bg-amber-300',
                            green: 'bg-emerald-300',
                            neutral: 'bg-slate-300',
                        }[view.tone]
                    "
                ></span
                >{{ view.state }}</strong
            >
            <span v-if="view.misses.length" class="text-teal-100"
                >{{ view.misses.length }}
                {{ view.misses.length === 1 ? 'measure' : 'measures' }}
                behind</span
            >
        </button>
        <div
            class="flex flex-col justify-center border-r border-slate-200 px-4 py-2"
        >
            <span class="font-bold text-teal-800"
                >{{ view.goal.label }} · {{ view.unit }}
                {{ view.end }} goal</span
            >
            <strong class="text-xl"
                >{{ view.goal.actual }}
                <span class="text-sm font-medium text-slate-500"
                    >/ {{ view.goal.target }}</span
                ></strong
            >
            <span>{{ view.context }}</span>
        </div>
        <div
            class="flex flex-col justify-center border-r border-slate-200 px-4 py-2"
        >
            <span class="font-bold text-teal-800">{{
                view.issue?.label ?? 'Lead measure'
            }}</span>
            <template v-if="view.issue">
                <strong class="text-xl"
                    >{{ view.issue.actual }}
                    <span class="text-sm font-medium text-slate-500"
                        >/ {{ view.issue.target }}</span
                    ></strong
                >
                <span>{{ view.detail }}</span>
            </template>
            <span v-else>Choose a lead in Edit map.</span>
        </div>
        <div class="flex flex-col justify-center gap-1 bg-teal-50/60 px-4 py-2">
            <strong class="text-teal-900">{{
                reviews
                    ? 'Next action'
                    : view.owner
                      ? view.owner +
                        (view.open ? ' · Board deadline ' : ' · Due ') +
                        view.due
                      : 'Next review'
            }}</strong>
            <p class="wrap-anywhere">{{ view.action }}</p>
        </div>
    </section>
</template>
