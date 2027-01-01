<script setup lang="ts">
import { publication } from '@/routes';

defineProps<{ slug: string; title: string }>();
</script>
<template>
    <div class="flex flex-wrap gap-2 text-sm font-semibold">
        <a
            :href="publication.url(slug, { query: { inline: 1 } })"
            target="_blank"
            rel="noopener"
            :aria-label="'Read online — ' + title + ' (opens in a new tab)'"
            class="rounded-full bg-teal-800 px-3 py-3 text-white hover:bg-teal-900"
            >Read online ↗</a
        >
        <a
            :href="publication.url(slug)"
            :aria-label="'Download PDF — ' + title"
            class="rounded-full border border-teal-800 px-3 py-3 text-teal-900 hover:bg-teal-50"
            >Download PDF ↓</a
        >
    </div>
</template>
