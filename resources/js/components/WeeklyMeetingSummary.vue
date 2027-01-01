<script setup lang="ts">
import { computed, ref } from 'vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import ProfilePicker from '@/components/ProfilePicker.vue';
import { documentReference } from '@/composables/documentReference';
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
import {
    activeProfile,
    exporting,
    exportProfile,
} from '@/composables/organizationProfiles';
import { meetingAccountability } from '@/composables/weeklyMeeting';
import { brandedPdf } from '@/routes/studio';

const props = defineProps<{
    revision: string;
    review: WeeklyReview;
    earlier: WeeklyReview[];
}>();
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
const packet = ref(false);
const pdfQuery = computed(() => ({
    weekly: props.review.date,
    weekly_packet: packet.value ? '1' : '0',
}));
const profile = computed(() => {
    const org = activeProfile.value ?? {
        organization: 'OPPM Studio',
        classification: 'Internal',
        color: '#08776A',
        reference: '',
        logo: '',
    };

    return {
        ...org,
        reference:
            org.reference ||
            documentReference(
                org.organization,
                title.value,
                new URLSearchParams(pdfQuery.value),
            ),
    };
});
function pdf(preview: boolean) {
    const url = brandedPdf.url({
        query: { ...pdfQuery.value, revision: props.revision },
    });

    return exportProfile(
        url,
        profile.value,
        preview,
        1,
        false,
        undefined,
        undefined,
        summary.value,
    );
}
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
        <div class="p-3">
            <fieldset
                class="space-y-2 rounded-lg bg-teal-50 p-3"
                :disabled="exporting"
            >
                <legend class="font-bold text-teal-900">PDF contents</legend>
                <label class="flex items-center gap-2"
                    ><input
                        v-model="packet"
                        type="radio"
                        :value="false"
                    />Weekly meeting summary</label
                >
                <label class="flex items-center gap-2 font-semibold"
                    ><input
                        v-model="packet"
                        type="radio"
                        :value="true"
                        :disabled="!review.snapshotOrigin"
                    />Weekly execution review packet</label
                >
                <p v-if="!review.snapshotOrigin">
                    This review has no saved OPPM.
                </p>
                <p v-else-if="packet">
                    {{ review.snapshotOrigin }} OPPM for
                    {{ review.date }} followed by the meeting summary.
                </p>
            </fieldset>
            <ProfilePicker />
            <p class="mb-2 font-mono">
                {{ profile.reference }} · {{ profile.classification }}
            </p>
            <div class="grid grid-cols-2 gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-teal-800 p-2 font-semibold"
                    :disabled="exporting"
                    @click="pdf(true)"
                >
                    Preview PDF
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-teal-800 p-2 font-semibold text-white"
                    :disabled="exporting"
                    @click="pdf(false)"
                >
                    Download PDF
                </button>
            </div>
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
