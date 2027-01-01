<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { BoardDecision } from '@/components/BoardDecisions.vue';
import BookBranding from '@/components/BookBranding.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import MeetingComparison from '@/components/MeetingComparison.vue';
import ProfilePdfLink from '@/components/ProfilePdfLink.vue';
import ProfilePicker from '@/components/ProfilePicker.vue';
import { meetingSummary } from '@/composables/decisionRegister';
import { activeProfile } from '@/composables/organizationProfiles';
import { archiveMeeting, pdf } from '@/routes/studio';

type RecordData = {
    project: string;
    items: BoardDecision[];
    narrative: { heading: string; text: string };
};
const props = defineProps<{
    project: string;
    reviews: WeeklyReview[];
    revision: string;
}>();
const meetings = computed(() =>
    props.reviews.filter((row) => row.snapshotOrigin),
);
const bookOpen = ref(false);
const branding = ref(false);
const from = ref(meetings.value.at(-12)?.date ?? meetings.value[0]?.date);
const to = ref(meetings.value.at(-1)?.date ?? '');
const included = computed(() =>
    meetings.value.filter(
        (row) => row.date >= from.value && row.date <= to.value,
    ),
);
const bookUrl = computed(() =>
    pdf.url({
        query: {
            revision: props.revision,
            book_from: from.value,
            book_to: to.value,
            download: 1,
        },
    }),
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
            <button
                v-if="meetings.length >= 2"
                :aria-expanded="bookOpen"
                class="mb-3 w-full cursor-pointer rounded-lg border border-teal-800 bg-white px-3 py-2 font-semibold aria-expanded:bg-teal-100"
                @click="
                    bookOpen = !bookOpen;
                    comparing = false;
                "
            >
                {{ bookOpen ? 'Back to archive' : 'Board reporting book' }}
            </button>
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
                        bookOpen = false;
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
        <section
            v-if="bookOpen"
            aria-label="Board reporting book"
            class="min-w-0"
        >
            <h3 class="text-xl font-bold">Board reporting book</h3>
            <p class="mt-1 text-sm">
                Choose 2–12 full packets. Scoreboard-only reviews are excluded.
            </p>
            <div
                class="my-4 grid grid-cols-2 gap-3 rounded-xl bg-teal-900 p-4 text-white"
            >
                <label
                    >First meeting<select
                        v-model="from"
                        class="mt-1 block w-full rounded bg-white p-2 text-teal-950"
                    >
                        <option
                            v-for="row in meetings.slice(0, -1)"
                            :key="row.date"
                        >
                            {{ row.date }}
                        </option>
                    </select></label
                >
                <label
                    >Last meeting<select
                        v-model="to"
                        class="mt-1 block w-full rounded bg-white p-2 text-teal-950"
                    >
                        <option
                            v-for="row in meetings.slice(1)"
                            :key="row.date"
                        >
                            {{ row.date }}
                        </option>
                    </select></label
                >
            </div>
            <p v-if="included.length < 2 || included.length > 12" role="alert">
                Select a later end date and include up to 12 packets.
            </p>
            <template v-else
                ><ProfilePicker />
                <label
                    v-if="!activeProfile"
                    class="mb-4 flex cursor-pointer items-center gap-2 font-semibold"
                    ><input type="checkbox" v-model="branding" />Use
                    organization branding</label
                >
                <BookBranding
                    :project="project"
                    v-if="branding && !activeProfile"
                    @saved="branding = false"
                    :from="from"
                    :to="to"
                    :revision="revision"
                />
                <template v-else>
                    <h4 class="font-bold">
                        {{ activeProfile?.classification ?? 'Confidential' }} ·
                        A4 landscape
                    </h4>
                    <div class="my-3 rounded-lg bg-teal-100/70 p-4">
                        <strong
                            >{{
                                activeProfile?.organization ?? 'OPPM Studio'
                            }}
                            cover · Linked contents · Executive overview</strong
                        >
                        <p>
                            Includes the project leader, reporting period and a
                            numbered confidentiality footer on every page.
                        </p>
                    </div>
                    <ol class="space-y-2">
                        <li
                            v-for="row in included"
                            :key="row.date"
                            class="flex flex-wrap justify-between gap-2 rounded-lg border border-teal-900/15 bg-white p-3"
                        >
                            <strong
                                >{{ row.date }} ·
                                {{ row.snapshotOrigin }}</strong
                            ><span>OPPM + meeting summary</span>
                        </li>
                    </ol>
                    <ProfilePdfLink
                        :project="project"
                        class="mt-5 inline-block rounded-lg bg-teal-800 px-4 py-3 font-semibold text-white"
                        :href="bookUrl"
                        download
                        >Download reporting book PDF</ProfilePdfLink
                    ></template
                >
            </template>
        </section>
        <section
            v-else
            aria-label="Meeting record"
            class="min-w-0 wrap-anywhere"
        >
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
                    <ProfilePdfLink
                        :project="project"
                        v-if="entry && !comparing"
                        class="rounded-lg bg-teal-800 px-3 py-2 font-semibold text-white"
                        :href="packet"
                        download
                        >Download board packet</ProfilePdfLink
                    >
                </div>
            </div>
            <ProfilePicker v-if="!comparing && entry" />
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
