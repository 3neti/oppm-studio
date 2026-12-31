<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Maximize2, X, ZoomIn, ZoomOut } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import ExampleSheet from '@/components/ExampleSheet.vue';
import LaunchFilm from '@/components/LaunchFilm.vue';
import MagnifiedSheet from '@/components/MagnifiedSheet.vue';
import OrderReview from '@/components/OrderReview.vue';
import { home, publication } from '@/routes';
import { download } from '@/routes/examples';

const papers = [
    {
        title: 'The One-Page Execution System',
        kind: 'Executive white paper',
        cover: '/Execution-System.png',
        description:
            'Follow Ana’s store launch from Day 1 to Day 21 and see how her team responds when sales fall behind.',
        url: publication.url('white-paper'),
        details: '8 A4 pages · 1.6 MB',
    },
    {
        title: 'The One-Page Execution Map',
        kind: 'Technical white paper',
        cover: '/Execution-Map.png',
        description:
            'Present the Day 14 results to the board with an annotated OPPM and a five-minute script guided by 4DX.',
        url: publication.url('execution-map'),
        details: '20 A4 pages · 359 KB',
    },
];

type Day = 1 | 14 | 21;
type Review = {
    key: string;
    day: Day;
    score: string;
    elements: InstanceType<typeof ExampleSheet>['$props']['elements'];
};
const props = defineProps<{
    sections: { heading: string; html: string }[];
    reviews: Review[];
}>();
const chapters = computed(() =>
    props.sections.map((section) => ({
        ...section,
        review: props.reviews.find((r) =>
            section.heading.startsWith('Day ' + r.day + ' ·'),
        ),
    })),
);
const day = ref<Day>(1);
const selected = computed(
    () => props.reviews.find((r) => r.day === day.value)!,
);
const dialog = ref<HTMLDialogElement>();
const frame = ref<HTMLElement>();
const zoom = ref(1);
async function openPlan(d: Day, x = 0, y = 0) {
    day.value = d;
    zoom.value = 1;
    dialog.value?.showModal();
    await nextTick();
    const box = frame.value!;
    box.scrollTo(
        box.scrollWidth * x - box.clientWidth / 2,
        box.scrollHeight * y - box.clientHeight / 2,
    );
}
</script>
<template>
    <div class="story min-h-screen bg-[#fafbf8] text-[#183d37]">
        <Head :title="sections[0].heading" />
        <header class="border-b border-teal-900/15">
            <nav
                class="mx-auto flex max-w-6xl items-center justify-between px-5 py-5"
            >
                <a :href="home.url()" class="font-bold tracking-tight"
                    >OPPM Studio</a
                >
                <a
                    class="rounded-full bg-teal-800 px-4 py-2.5 text-sm font-semibold text-white"
                    :href="home.url()"
                    >Explore the demo →</a
                >
            </nav>
        </header>
        <main>
            <article>
                <header class="bg-[#e6f2eb] px-5 py-10 text-center sm:py-16">
                    <p
                        class="text-xs font-bold tracking-[.18em] text-teal-800 uppercase"
                    >
                        The First 100 Orders · Simulation
                    </p>
                    <h1
                        class="mx-auto mt-6 mb-4 max-w-4xl font-serif text-[clamp(2.6rem,6vw,5rem)] leading-[1.02] tracking-tight text-balance"
                    >
                        On schedule.
                        <em class="block text-teal-800">Off target.</em>
                    </h1>
                    <p
                        class="mb-7 text-base font-semibold text-balance text-[#264e45] sm:text-xl"
                    >
                        One page. One goal. Everyone accountable.
                    </p>
                    <nav
                        aria-label="Jump to a review"
                        class="flex justify-center gap-2"
                    >
                        <a
                            v-for="r in reviews"
                            :key="r.day"
                            :href="'#day-' + r.day"
                            class="rounded-full border border-teal-800/40 bg-white/60 px-4 py-3 text-sm font-semibold hover:bg-white"
                            >Day {{ r.day }} ↓</a
                        >
                    </nav>
                    <LaunchFilm cut="walkthrough" />
                    <a
                        href="#resources"
                        class="mt-4 inline-block font-semibold text-teal-900 underline underline-offset-4"
                        >Free white papers and worksheet ↓</a
                    >
                </header>
                <div
                    v-for="(chapter, i) in chapters"
                    :id="
                        chapter.review ? 'day-' + chapter.review.day : undefined
                    "
                    :key="chapter.heading"
                    class="mx-auto px-5 py-9 sm:py-12"
                    :class="
                        chapter.review
                            ? 'max-w-7xl border-t border-teal-900/20 lg:grid lg:grid-cols-[4fr_5fr] lg:items-start lg:gap-x-12'
                            : 'max-w-[710px]'
                    "
                >
                    <h2
                        v-if="i"
                        class="mb-6 font-serif text-3xl leading-tight tracking-tight sm:text-4xl lg:col-span-2"
                    >
                        {{ chapter.heading }}
                    </h2>
                    <figure
                        v-if="chapter.review"
                        class="mb-7 overflow-hidden rounded-2xl border border-teal-900/15 bg-white shadow-sm lg:sticky lg:top-4 lg:col-start-2 lg:row-start-2"
                    >
                        <figcaption
                            class="flex items-center justify-between gap-2 bg-[#e6f2eb] px-3 py-2 text-sm font-semibold sm:px-5"
                        >
                            {{ chapter.review.score }}
                            <button
                                class="flex min-h-11 items-center gap-2 text-teal-900 hover:underline"
                                :aria-label="
                                    'Enlarge Day ' + chapter.review.day
                                "
                                @click="openPlan(chapter.review.day)"
                            >
                                <Maximize2 :size="16" />Enlarge
                            </button>
                        </figcaption>
                        <MagnifiedSheet
                            :title="'Day ' + chapter.review.day"
                            :elements="chapter.review.elements"
                            @enlarge="
                                (x, y) => openPlan(chapter.review!.day, x, y)
                            "
                        />
                        <a
                            class="block border-t border-teal-900/10 px-5 py-3 text-sm font-semibold text-teal-800 hover:underline"
                            :href="download.url([chapter.review.key, 'pdf'])"
                            >Download Day {{ chapter.review.day }} PDF ↓</a
                        >
                    </figure>
                    <div
                        class="copy min-w-0 text-[1.09rem] leading-[1.72] text-[#243e39] sm:text-lg"
                        :class="{
                            'lg:col-start-1 lg:row-start-2': chapter.review,
                        }"
                        v-html="chapter.html"
                    />
                </div>
            </article>
            <section
                id="resources"
                aria-labelledby="resources-heading"
                class="bg-[#e6f2eb] px-5 py-12 sm:py-16"
            >
                <div class="mx-auto max-w-4xl">
                    <p
                        class="text-xs font-bold tracking-[.18em] text-teal-800 uppercase"
                    >
                        Free resources · No registration
                    </p>
                    <h2
                        id="resources-heading"
                        class="mt-3 mb-8 font-serif text-4xl tracking-tight"
                    >
                        Run your next project review
                    </h2>
                    <div class="grid gap-5 md:grid-cols-2">
                        <article
                            v-for="paper in papers"
                            :key="paper.url"
                            class="flex flex-col rounded-2xl border border-teal-900/15 bg-white p-6"
                        >
                            <div class="flex items-center gap-5">
                                <img
                                    :src="paper.cover"
                                    loading="lazy"
                                    alt=""
                                    width="96"
                                    height="136"
                                    class="w-20 shrink-0 shadow-md lg:w-24"
                                />
                                <div>
                                    <p
                                        class="text-xs font-bold tracking-wider text-teal-700 uppercase"
                                    >
                                        {{ paper.kind }}
                                    </p>
                                    <h3
                                        class="mt-2 font-serif text-2xl leading-tight text-balance lg:text-3xl"
                                    >
                                        {{ paper.title }}
                                    </h3>
                                </div>
                            </div>
                            <p class="my-5 grow leading-relaxed">
                                {{ paper.description }}
                            </p>
                            <a
                                :href="paper.url"
                                :aria-label="'Download PDF — ' + paper.title"
                                class="self-start rounded-full bg-teal-800 px-5 py-3 text-sm font-semibold text-white hover:bg-teal-900"
                                >Download PDF ↓</a
                            >
                            <p class="mt-2 text-sm text-teal-900">
                                {{ paper.details }}
                            </p>
                        </article>
                    </div>
                    <div
                        class="mt-7 flex flex-col items-start gap-4 border-t border-teal-900/25 pt-6 md:flex-row md:items-center md:justify-between"
                    >
                        <div>
                            <h3 class="font-serif text-2xl">
                                Review agenda and worksheet
                            </h3>
                            <p class="mt-2">
                                Run a 15-minute review and record the next
                                action, owner and review date.
                            </p>
                        </div>
                        <div class="shrink-0">
                            <a
                                :href="publication.url('worksheet')"
                                class="inline-block rounded-full border border-teal-800 px-5 py-3 text-sm font-semibold text-teal-900 hover:bg-white"
                                >Download worksheet ↓</a
                            >
                            <p class="mt-2 text-sm text-teal-900">
                                PDF · 2 A4 pages · 240 KB
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </main>
        <dialog
            ref="dialog"
            aria-label="Enlarged plan"
            class="m-auto max-h-[96dvh] w-[96vw] max-w-none rounded-xl bg-white text-teal-950 backdrop:bg-black/65 open:flex open:flex-col"
        >
            <div class="flex items-center justify-between px-3 py-1 sm:px-6">
                <strong>Day {{ day }}</strong>
                <div class="flex items-center">
                    <button
                        aria-label="Zoom out"
                        :disabled="zoom <= 1"
                        @click="zoom -= 0.5"
                    >
                        <ZoomOut />
                    </button>
                    <button
                        aria-label="Zoom in"
                        :disabled="zoom >= 4"
                        @click="zoom += 0.5"
                    >
                        <ZoomIn />
                    </button>
                    <button
                        aria-label="Close preview"
                        autofocus
                        @click="dialog?.close()"
                    >
                        <X />
                    </button>
                </div>
            </div>
            <OrderReview v-model="day" :busy="false" :score="selected.score" />
            <div
                ref="frame"
                tabindex="0"
                class="overflow-auto bg-slate-100 p-2"
            >
                <div
                    :style="{
                        width: zoom * 100 + '%',
                        minWidth: 760 * zoom + 'px',
                    }"
                >
                    <ExampleSheet
                        :title="'Day ' + day"
                        :elements="selected.elements"
                    />
                </div>
            </div>
        </dialog>
    </div>
</template>
<style scoped>
.story {
    color-scheme: light;
}
button {
    cursor: pointer;
}
dialog button {
    display: grid;
    place-items: center;
    min-width: 44px;
    min-height: 44px;
}
button:disabled {
    opacity: 0.4;
}
.copy :deep(p + p),
.copy :deep(blockquote),
.copy :deep(table) {
    margin-block: 1.1em;
}
.copy :deep(a) {
    color: #096758;
    text-decoration: underline;
    text-underline-offset: 3px;
    font-weight: 600;
}
.copy :deep(blockquote) {
    border-left: 3px solid #147963;
    padding-left: 1rem;
    color: #096758;
    font:
        italic 1.45rem/1.4 Georgia,
        serif;
}
.copy :deep(table) {
    width: 100%;
    font-size: 0.88rem;
    line-height: 1.45;
    text-align: left;
}
.copy :deep(th) {
    background: #e6f2eb;
}
.copy :deep(:is(th, td)) {
    padding: 0.55rem;
    border-bottom: 1px solid #cadbd5;
}
.copy :deep(hr) {
    margin: 2rem 0;
    color: #cadbd5;
}
.copy :deep(hr + p) {
    font-size: 0.9rem;
}
:global(body:has(dialog[open])) {
    overflow: hidden;
}
</style>
