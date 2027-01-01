<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BoardDecision } from '@/components/BoardDecisions.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import MeetingComparison from '@/components/MeetingComparison.vue';
import ProfilePdfLink from '@/components/ProfilePdfLink.vue';
import ProfilePicker from '@/components/ProfilePicker.vue';
import { meetingSummary } from '@/composables/decisionRegister';

import { pdf } from '@/routes/studio';

const props = defineProps<{
    revision: string;
    project: string;
    items: BoardDecision[];
    reviews: WeeklyReview[];
}>();
const comparing = ref(false);
const meetings = computed(() =>
    props.reviews.filter((review) => review.snapshotOrigin),
);
const dates = computed(() =>
    [...new Set([...props.items, ...props.reviews].map((entry) => entry.date))]
        .sort()
        .reverse(),
);
const date = ref(dates.value[0]);
const summary = computed(() =>
    meetingSummary(props.items, props.reviews, date.value),
);
const sections = computed(() => [
    { title: 'Decisions made', rows: summary.value.decisions },
    { title: 'Open from earlier meetings', rows: summary.value.open },
    { title: 'Closed at this meeting', rows: summary.value.closed },
]);
const origin = computed(
    () =>
        props.reviews.find((review) => review.date === date.value)
            ?.snapshotOrigin,
);
function documentUrl(packet: boolean, historical = false) {
    return pdf.url({
        query: {
            revision: props.revision,
            meeting: date.value,
            packet: packet ? 1 : 0,
            historical: historical ? 1 : 0,
            download: 1,
        },
    });
}
const report = ref<HTMLElement>();
function download() {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(
        new Blob(
            [
                'Board meeting summary\n' +
                    props.project +
                    '\n' +
                    date.value +
                    '\nNext review · ' +
                    (summary.value.next ?? 'Not scheduled') +
                    '\n\n' +
                    report.value?.innerText,
            ],
            { type: 'text/plain;charset=utf-8' },
        ),
    );
    link.download = 'Board-summary-' + date.value + '.txt';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}
</script>
<template>
    <div class="mt-3 text-sm wrap-anywhere">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold text-teal-800">{{ project }}</p>
            <button
                v-if="meetings.length >= 2"
                class="cursor-pointer font-semibold underline"
                @click="comparing = !comparing"
            >
                {{ comparing ? 'Back to summary' : 'Compare meetings' }}
            </button>
        </div>
        <MeetingComparison
            v-if="comparing && meetings.length >= 2"
            :meetings="meetings"
            :selected="date"
            :revision="revision"
        />
        <template v-else>
            <div
                class="my-4 flex flex-wrap items-end gap-4 rounded-xl bg-teal-900 p-4 text-white"
            >
                <label class="grid gap-1 text-xs"
                    >Meeting date<select
                        v-model="date"
                        class="rounded bg-white p-2 text-sm font-bold text-teal-950"
                    >
                        <option v-for="day in dates" :key="day">
                            {{ day }}
                        </option>
                    </select></label
                >
                <div class="mr-auto grid gap-1 text-xs">
                    Next review<strong class="py-2 text-sm">{{
                        summary.next ?? 'Not scheduled'
                    }}</strong>
                </div>
                <button
                    class="cursor-pointer rounded-lg border border-white/60 px-3 py-2 font-semibold"
                    @click="download"
                >
                    Download text
                </button>
            </div>
            <div
                class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-teal-900/20 bg-white p-3"
            >
                <div>
                    <strong
                        >{{
                            origin
                                ? origin + ' OPPM snapshot'
                                : 'No OPPM snapshot saved'
                        }}
                        · {{ date }}</strong
                    >
                    <p class="text-xs">
                        {{
                            origin
                                ? 'Includes the meeting record saved with this sheet.'
                                : 'Only the current sheet is available for this date.'
                        }}
                    </p>
                </div>
                <ProfilePdfLink
                    :project="project"
                    v-if="origin"
                    class="rounded-lg bg-teal-800 px-3 py-2 font-semibold text-white"
                    :href="documentUrl(true, true)"
                    download
                    >Historical packet PDF</ProfilePdfLink
                >
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <ProfilePdfLink
                    :project="project"
                    class="font-semibold underline"
                    :href="documentUrl(true)"
                    download
                    >Current OPPM + summary PDF</ProfilePdfLink
                >
                <ProfilePdfLink
                    :project="project"
                    class="font-semibold underline"
                    :href="documentUrl(false)"
                    download
                    >Summary PDF</ProfilePdfLink
                >
                <span class="text-xs">A4 landscape</span>
            </div>
            <ProfilePicker />
            <div ref="report">
                <section
                    v-for="group in sections"
                    :key="group.title"
                    class="mt-4"
                >
                    <h3 class="mb-2 font-bold">
                        {{ group.title }} · {{ group.rows.length }}
                    </h3>
                    <p v-if="!group.rows.length" class="text-xs text-slate-600">
                        None recorded.
                    </p>
                    <article
                        v-for="row in group.rows"
                        :key="row.id"
                        class="mb-2 rounded-xl border border-teal-900/15 bg-white p-3"
                    >
                        <div
                            class="flex flex-wrap justify-between gap-2 text-xs font-bold"
                        >
                            <span>{{ row.outcome }} · {{ row.date }}</span>
                            <span
                                :class="
                                    row.status === 'Completed'
                                        ? 'text-teal-800'
                                        : row.status === 'Overdue'
                                          ? 'text-red-800'
                                          : 'text-amber-800'
                                "
                                >{{ row.status }} · Due {{ row.due }}</span
                            >
                        </div>
                        <p class="my-1 font-semibold">{{ row.decision }}</p>
                        <p>
                            <strong>{{ row.owner }}</strong> · {{ row.action }}
                        </p>
                        <p
                            v-if="row.history.length"
                            class="mt-1 text-xs text-slate-600"
                        >
                            Review · {{ row.history.at(-1)?.date }} ·
                            {{ row.history.at(-1)?.result }}
                        </p>
                    </article>
                </section>
            </div>
        </template>
    </div>
</template>
