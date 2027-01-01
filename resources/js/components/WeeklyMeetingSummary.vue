<script setup lang="ts">
import { computed } from 'vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import { executionExceptions } from '@/composables/executionExceptions';
import {
    projectPaces,
    storePace,
    includeForecasts,
} from '@/composables/executionPace';
import {
    planScoreboard,
    storeScoreboard,
} from '@/composables/executionScoreboard';
import { meetingAccountability } from '@/composables/weeklyMeeting';

const props = defineProps<{ review: WeeklyReview; earlier: WeeklyReview[] }>();
const summary = computed(() => {
    const r = props.review,
        c = r.meeting;
    const { prior, next, actions } = meetingAccountability(
        r,
        props.earlier.at(-1),
    );
    const plan = c
        ? { ...c, dashboard: r.scoreboard, outcome: c.outcome ?? undefined }
        : null;
    const store = c && c.ordersAt14 !== null ? (c.day as 1 | 14 | 21) : null;
    const scores = store
        ? storeScoreboard(r.scoreboard, store, 40, 50)
        : plan
          ? planScoreboard(plan)
          : null;
    const amount = (m: WeeklyReview['scoreboard'][number], n: number) =>
        (m.currency ? (m.currency_code ?? 'USD') + ' ' : '') +
        n.toLocaleString('en-US');
    const readings =
        scores?.map(
            (row) =>
                row.label +
                ' · ' +
                row.actual +
                ' / ' +
                row.target +
                (row.expected === '—' ? '' : ' · expected ' + row.expected),
        ) ??
        r.scoreboard.map(
            (m) =>
                m.label +
                ' · ' +
                amount(m, m.current) +
                ' / ' +
                amount(m, m.target),
        );
    let exceptions = [
        'Checkpoint and schedule context unavailable for this older review.',
    ];

    if (scores && plan) {
        const orders = {
            ...r.scoreboard[2],
            label: 'Paid orders',
            current: plan.ordersAt14 ?? 0,
        };
        const findings = store
            ? executionExceptions(
                  scores,
                  store,
                  [{ metric: 'Paid orders', period: 14, target: 40 }],
                  [{ cutoff: 'Day 14', scoreboard: [orders] }],
              )
            : executionExceptions(
                  scores,
                  plan.day,
                  plan.checks,
                  props.earlier,
                  plan.periodDays,
              );
        const rates = store
            ? [storePace(store, r.scoreboard[2], plan.days, orders.current)]
            : projectPaces(plan, props.earlier);
        exceptions = includeForecasts(findings, rates).map(
            (item) => item.kind + ' · ' + item.label + ' — ' + item.detail,
        );
    }

    return [
        { title: 'Wildly important goal', lines: [r.wig] },
        { title: 'Scoreboard · actual / target', lines: readings },
        { title: 'Exceptions and checkpoints', lines: exceptions },
        {
            title:
                'Previous commitments' +
                (props.earlier.at(-1)?.commitments.length
                    ? ' · due ' + props.earlier.at(-1)?.next
                    : ''),
            lines: prior,
        },
        { title: 'Board actions', lines: actions },
        { title: 'Commitments due ' + r.next, lines: next },
    ].map((section) => ({
        ...section,
        lines: section.lines.length ? section.lines : ['None recorded.'],
    }));
});
const title = computed(
    () => props.review.meeting?.project || 'Weekly meeting summary',
);
const dates = computed(
    () =>
        props.review.date +
        ' · ' +
        props.review.cutoff +
        ' · Next review ' +
        props.review.next,
);
function download() {
    const text = [
        title.value,
        dates.value,
        ...summary.value.map(
            (section) => section.title + '\n' + section.lines.join('\n'),
        ),
    ].join('\n\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(
        new Blob([text], { type: 'text/plain;charset=utf-8' }),
    );
    link.download = 'Weekly-meeting-' + props.review.date + '.txt';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}
</script>
<template>
    <article
        aria-label="Weekly meeting summary"
        class="mt-3 overflow-hidden rounded-xl border border-teal-900/15 bg-white text-xs wrap-anywhere"
    >
        <header class="bg-teal-950 p-3 text-white">
            <p class="font-bold tracking-wider text-teal-200 uppercase">
                Weekly meeting summary
            </p>
            <h3 class="my-1 font-serif text-xl">{{ title }}</h3>
            <p>{{ dates }}</p>
        </header>
        <div
            v-for="section in summary"
            :key="section.title"
            class="space-y-1 border-b border-teal-900/10 p-3"
        >
            <h4 class="font-bold text-teal-900">{{ section.title }}</h4>
            <p
                v-for="(line, i) in section.lines"
                :key="i"
                class="leading-relaxed"
                :class="{
                    'border-l-2 border-amber-500 pl-2':
                        section.title === 'Exceptions and checkpoints' &&
                        !/^(Met|Recovered|None)/.test(line),
                }"
            >
                {{ line }}
            </p>
        </div>
        <button
            type="button"
            class="w-full cursor-pointer bg-teal-50 p-3 font-bold text-teal-900 underline"
            @click="download"
        >
            Download summary (.txt)
        </button>
    </article>
</template>
