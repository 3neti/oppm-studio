<script setup lang="ts">
import { publication } from '@/routes';

defineProps<{ heading: 'h2' | 'h3' }>();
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
</script>
<template>
    <div>
        <div class="grid gap-5 md:grid-cols-2">
            <article
                v-for="paper in papers"
                :key="paper.url"
                class="flex flex-col rounded-2xl border border-teal-900/15 bg-white p-4 sm:p-6"
            >
                <div class="flex items-center gap-4">
                    <img
                        :src="paper.cover"
                        loading="lazy"
                        alt=""
                        width="96"
                        height="136"
                        class="w-16 shrink-0 shadow-md min-[375px]:w-20 lg:w-24"
                    />
                    <div>
                        <p
                            class="text-xs font-bold tracking-wider text-teal-700 uppercase"
                        >
                            {{ paper.kind }}
                        </p>
                        <component
                            :is="heading"
                            class="mt-2 font-serif text-xl leading-tight text-balance min-[375px]:text-2xl lg:text-3xl"
                        >
                            {{ paper.title }}
                        </component>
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
                <component :is="heading" class="font-serif text-2xl">
                    Review agenda and worksheet
                </component>
                <p class="mt-2">
                    Run a 15-minute review and record the next action, owner and
                    review date.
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
</template>
