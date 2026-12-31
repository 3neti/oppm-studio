<script setup lang="ts">
const day = defineModel<1 | 14 | 21>({ required: true });
defineProps<{ busy: boolean; score: string | null }>();
const reviews = {
    1: {
        label: 'The plan',
        note: 'Open by Day 7. Reach 40 paid orders by Day 14 and 100 by Day 30.',
    },
    14: {
        label: 'The gap',
        note: 'All 8 launch tasks are done. Orders are 16 short of 40. Ben takes afternoons to lift same-day replies from 60%.',
    },
    21: {
        label: 'The response',
        note: 'Same-day replies hit 90%. With 51 orders left in 9 days, Ana checks failed payments by Day 23.',
    },
} as const;
</script>

<template>
    <div class="px-3 pb-3 sm:px-6">
        <div
            role="group"
            aria-label="Store launch snapshots"
            class="grid grid-cols-3 gap-1 rounded-xl bg-[#edf3f0] p-1"
        >
            <button
                v-for="d in [1, 14, 21] as const"
                :key="d"
                type="button"
                :aria-pressed="day === d"
                :disabled="busy"
                class="flex min-h-11 cursor-pointer flex-col items-center justify-center gap-x-2 rounded-lg text-sm text-[#365950] hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-700 aria-pressed:bg-[#096758] aria-pressed:text-white sm:flex-row"
                @click="day = d"
            >
                <strong>Day {{ d }}</strong
                ><span class="text-xs">{{ reviews[d].label }}</span>
            </button>
        </div>
        <div
            role="status"
            aria-atomic="true"
            class="mt-3 flex flex-col gap-x-4 gap-y-1 text-[13px] leading-snug sm:min-h-10 sm:flex-row sm:items-center"
        >
            <strong
                class="shrink-0 text-base tabular-nums"
                :class="day === 14 ? 'text-amber-800' : 'text-teal-800'"
                >{{ score }}</strong
            >
            <span class="text-[#405953]">{{ reviews[day].note }}</span>
        </div>
    </div>
</template>
