<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PublicationShelf from '@/components/PublicationShelf.vue';
import { article, home } from '@/routes';
</script>
<template>
    <div class="min-h-dvh bg-[#e6f2eb] text-[#183d37]">
        <Head title="Publications · OPPM Studio" />
        <header class="border-b border-teal-900/15 bg-white">
            <nav
                class="mx-auto flex max-w-6xl items-center justify-between gap-2 px-4 py-4 sm:px-6"
            >
                <a :href="home.url()" class="font-bold tracking-tight"
                    >OPPM Studio</a
                >
                <a
                    :href="home.url()"
                    class="rounded-full bg-teal-800 px-4 py-3 text-sm font-semibold text-white hover:bg-teal-900"
                    >Explore the demo →</a
                >
            </nav>
        </header>
        <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6 sm:py-12">
            <p
                class="text-xs font-bold tracking-[.18em] text-teal-800 uppercase"
            >
                Free downloads · No registration
            </p>
            <h1 class="mt-3 font-serif text-5xl tracking-tight sm:text-6xl">
                Publications
            </h1>
            <p class="mt-4 mb-8 max-w-2xl text-lg leading-relaxed">
                How do you know when a project is on schedule but off target?
                Follow a store launch, then use the same one-page plan to brief
                your board.
            </p>
            <PublicationShelf heading="h2" />
            <a
                :href="article.url()"
                class="mt-8 inline-block font-semibold text-teal-800 underline underline-offset-4"
                >Read the interactive case study · The First 100 Orders →</a
            >
        </main>
    </div>
</template>
