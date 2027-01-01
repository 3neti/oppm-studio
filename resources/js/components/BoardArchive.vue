<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { BoardDecision } from '@/components/BoardDecisions.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import MeetingComparison from '@/components/MeetingComparison.vue';
import { meetingSummary } from '@/composables/decisionRegister';
import { archiveMeeting, pdf } from '@/routes/studio';

type RecordData = {
    project: string;
    items: BoardDecision[];
    narrative: { heading: string; text: string };
};
const props = defineProps<{ reviews: WeeklyReview[]; revision: string }>();
const meetings = computed(() =>
    props.reviews.filter((row) => row.snapshotOrigin),
);
const dates = computed(() => [...props.reviews].reverse());
const selected = ref(dates.value[0].date);
const review = computed(
    () =>
        dates.value.find((row) => row.date === selected.value) ??
        dates.value[0],
);
const entry = ref<RecordData>();
const failed = ref(false);
const comparing = ref(false);
const groups = computed(() => {
    const summary = meetingSummary(
        entry.value?.items ?? [],
        props.reviews,
        review.value.date,
    );

    return [
        { title: 'Decisions made', rows: summary.decisions },
        { title: 'Carried forward', rows: summary.open },
        { title: 'Closed', rows: summary.closed },
    ];
});
const packet = computed(() =>
    pdf.url({
        query: {
            revision: props.revision,
            meeting: review.value.date,
            packet: 1,
            historical: 1,
            download: 1,
        },
    }),
);
watch(
    [review, () => props.revision],
    async ([row, revision], _, cleanup) => {
        comparing.value = false;
        entry.value = undefined;
        failed.value = false;

        if (!row.snapshotOrigin) {
            return;
        }

        const controller = new AbortController();
        cleanup(() => controller.abort());

        try {
            const response = await fetch(
                archiveMeeting.url(row.date, { query: { revision } }),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            );

            if (!response.ok) {
                throw new Error();
            }

            const data = await response.json();

            if (!controller.signal.aborted) {
                entry.value = data;
            }
        } catch {
            if (!controller.signal.aborted) {
                failed.value = true;
            }
        }
    },
    { immediate: true },
);
</script>
<template>
    <div class="mt-5 grid gap-5 md:grid-cols-[13rem_minmax(0,1fr)]">
        <nav aria-label="Saved meetings" class="min-w-0">
            <h3 class="mb-3 font-semibold">
                {{ reviews.length }} reviews · {{ meetings.length }} packets
            </h3>
            <div
                class="flex max-h-[58dvh] gap-2 overflow-auto pb-2 md:flex-col"
            >
                <button
                    v-for="row in dates"
                    :key="row.date"
                    class="shrink-0 cursor-pointer rounded-lg border border-teal-900/15 bg-white px-4 py-3 text-left aria-pressed:bg-teal-900 aria-pressed:text-white"
                    :aria-pressed="row.date === review.date"
                    @click="
                        selected = row.date;
                        comparing = false;
                    "
                >
                    <strong>{{ row.date }}</strong
                    ><span class="mt-1 block text-xs">{{
                        row.snapshotOrigin
                            ? row.snapshotOrigin + ' packet'
                            : 'Scoreboard only'
                    }}</span>
                </button>
            </div>
        </nav>
        <section aria-label="Meeting record" class="min-w-0 wrap-anywhere">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-lg font-semibold">
                    {{ comparing ? 'Compare archived meetings' : review.date }}
                </h3>
                <div class="flex flex-wrap items-center gap-3">
                    <button
                        v-if="meetings.length >= 2 && review.snapshotOrigin"
                        class="cursor-pointer font-semibold underline"
                        @click="comparing = !comparing"
                    >
                        {{ comparing ? 'Back to meeting' : 'Compare meetings' }}
                    </button>
                    <a
                        v-if="entry && !comparing"
                        class="rounded-lg bg-teal-800 px-3 py-2 font-semibold text-white"
                        :href="packet"
                        download
                        >Download board packet</a
                    >
                </div>
            </div>
            <MeetingComparison
                v-if="comparing"
                :meetings="meetings"
                :selected="review.date"
                :revision="revision"
            />
            <template v-else>
                <p class="mb-3 text-xs font-semibold">
                    {{ entry?.project ?? review.cutoff }} · Next review
                    {{ review.next }}
                </p>
                <p
                    v-if="!review.snapshotOrigin"
                    class="rounded-lg bg-amber-50 p-3 text-amber-950"
                >
                    Only the scoreboard was saved. No historical packet is
                    available for this meeting.
                </p>
                <p v-else-if="failed" role="alert">
                    Unable to load this meeting. Reload the plan and try again.
                </p>
                <p v-else-if="!entry" role="status">Loading meeting…</p>
                <article
                    v-else
                    class="rounded-lg border-l-4 border-teal-700 bg-teal-100/70 p-4"
                >
                    <h4 class="mb-1 font-semibold">
                        Executive update · {{ entry.narrative.heading }}
                    </h4>
                    <p class="leading-relaxed">{{ entry.narrative.text }}</p>
                </article>
                <div class="my-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <div
                        v-for="metric in review.scoreboard"
                        :key="metric.label"
                        class="rounded-lg border border-teal-900/10 bg-white p-2 text-xs"
                    >
                        {{ metric.label
                        }}<strong class="mt-1 block"
                            >{{
                                metric.currency
                                    ? (metric.currency_code ?? 'USD') + ' '
                                    : ''
                            }}{{ metric.current.toLocaleString('en-US') }} /
                            {{ metric.target.toLocaleString('en-US') }}</strong
                        >
                    </div>
                </div>
                <template v-if="entry">
                    <section
                        v-for="group in groups.filter((g) => g.rows.length)"
                        :key="group.title"
                        class="mt-3"
                    >
                        <h4 class="font-bold">
                            {{ group.title }} · {{ group.rows.length }}
                        </h4>
                        <article
                            v-for="row in group.rows"
                            :key="row.id"
                            class="mt-1 rounded-lg border border-teal-900/10 bg-white p-3"
                        >
                            <p class="text-xs font-bold">
                                {{ row.outcome }} · {{ row.decision }}
                            </p>
                            <p class="my-1">{{ row.action }}</p>
                            <p class="text-xs">
                                {{ row.owner }} · Due {{ row.due }} ·
                                {{ row.status }}
                            </p>
                        </article>
                    </section>
                    <p v-if="!groups.some((group) => group.rows.length)">
                        No board actions at this meeting.
                    </p>
                </template>
            </template>
        </section>
    </div>
</template>
