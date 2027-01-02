<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ExecutionMap from '@/components/ExecutionMap.vue';
import type { ReviewDay, ReviewData } from '@/components/ExecutionMap.vue';
import RehearsalSheet from '@/components/RehearsalSheet.vue';
import type { Mark } from '@/components/RehearsalSheet.vue';
import { grid, height, orderEvidence } from '@/composables/sheetGeometry';
import { publications } from '@/routes';
const props = defineProps<{
    reviews: Record<ReviewDay, ReviewData>;
    paper: number[];
    elements: Mark[];
    rowCount: number;
}>();
const stop = ref<number | null>(0);
const focus = ref(false);
const sheet = computed(() => ({
    elements: props.elements,
    paper: props.paper,
    box: focus.value ? grid : props.paper,
    highlights: orderEvidence(stop.value ?? 0, height / props.rowCount),
}));
function leave() {
    window.location.assign(publications.url());
}
</script>
<template>
    <div class="flex h-dvh flex-col bg-[#e6f2eb] text-teal-950">
        <Head title="Rehearse Day 14 · The First 100 Orders" />
        <header
            class="flex flex-wrap items-center justify-between gap-2 border-b border-teal-900/15 bg-white px-4 py-3 text-sm"
        >
            <a
                :href="publications.url()"
                class="font-semibold underline underline-offset-4"
                >← Publications</a
            >
            <h1 class="font-bold">The First 100 Orders · Day 14</h1>
            <div class="flex rounded-lg bg-teal-50 p-1">
                <button
                    v-for="mode in ['Paper', 'Focus']"
                    :key="mode"
                    :aria-pressed="focus === (mode === 'Focus')"
                    class="cursor-pointer rounded-md px-4 py-2 font-semibold aria-pressed:bg-teal-800 aria-pressed:text-white"
                    @click="focus = mode === 'Focus'"
                >
                    {{ mode }}
                </button>
            </div>
        </header>
        <main class="flex min-h-0 flex-1 flex-col lg:flex-row">
            <div class="min-h-0 min-w-0 flex-1 p-2 lg:p-5">
                <RehearsalSheet v-bind="sheet" />
            </div>
            <ExecutionMap
                rehearsal-only
                revision=""
                :active-day="14"
                :actions="[]"
                wig="100 paid orders by Day 30"
                :weekly-reviews="[]"
                :has-decisions="false"
                :has-reviews="false"
                :guide="null"
                :history="null"
                :notes="null"
                :change="null"
                :comparison-failed="false"
                :trends="false"
                :model-value="0"
                :day="14"
                v-model:stop="stop"
                :reviews="reviews"
                @close="leave"
                ><RehearsalSheet v-bind="sheet"
            /></ExecutionMap>
        </main>
    </div>
</template>
