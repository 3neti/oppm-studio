<script setup lang="ts">
import { usePreferredReducedMotion, useTransition } from '@vueuse/core';
import { computed } from 'vue';
import { leadPace, scoreDuration, scoreFrame } from '@/composables/leadPace';
const props = defineProps<{
    baseline: number;
    target?: number;
    measure: string;
    days: number;
    breakdown?: boolean;
}>();
const pace = computed(() => leadPace(props.baseline, props.target, props.days));
const reduced = usePreferredReducedMotion();
const value = useTransition(() => (pace.value ? props.baseline : 0), {
    duration: scoreDuration,
    disabled: computed(() => reduced.value === 'reduce'),
    transition: (t) => 1 - (1 - t) ** 2,
});
const frame = computed(() => scoreFrame(value.value, props.target || 1));
const unit = computed(() =>
    / sold$/i.test(props.measure)
        ? props.measure.replace(/ sold$/i, '').toLowerCase()
        : 'units',
);
const average = computed(() =>
    pace.value?.average.toLocaleString('en-US', { maximumFractionDigits: 2 }),
);
function span(n: number) {
    return n + (n === 1 ? ' day' : ' days');
}
</script>
<template>
    <section
        v-if="pace"
        class="score rounded-xl bg-teal-950 p-4 text-white tabular-nums"
    >
        <div aria-hidden="true">
            <div
                class="flex items-center justify-between gap-2 text-sm text-teal-100"
            >
                <span>{{ measure }} · {{ frame.count }} of {{ target }}</span
                ><strong class="text-lg text-white"
                    >{{
                        frame.remaining
                            ? Math.min(99, Math.round(frame.percent))
                            : 100
                    }}%</strong
                >
            </div>
            <div class="my-2 h-2.5 overflow-hidden rounded-full bg-teal-800">
                <div
                    class="score-fill h-full rounded-full bg-emerald-300"
                    :style="{ width: frame.percent + '%' }"
                ></div>
            </div>
            <strong class="block text-xl"
                >{{ frame.remaining }} {{ unit }} to go</strong
            >
            <p v-if="value === baseline" class="pace mt-1 text-teal-100">
                {{
                    pace.remaining
                        ? pace.remaining +
                          ' ÷ ' +
                          span(days) +
                          ' ≈ ' +
                          average +
                          ' per day'
                        : 'Target reached. No additional units needed.'
                }}
            </p>
        </div>
        <p role="status" class="sr-only">
            {{ measure }} · {{ baseline }} of {{ target }}. {{ pace.remaining }}
            {{ unit }} to go. {{ average }} per day.
        </p>
        <p
            v-if="breakdown && pace.extra"
            class="mt-2 border-t border-teal-700 pt-2 text-sm text-teal-100"
        >
            One way to get there · {{ pace.low + 1 }} on
            {{ span(pace.extra) }} and {{ pace.low }} on
            {{ span(pace.regular) }}.
        </p>
    </section>
    <p v-else>Set your starting count, target and duration to see the pace.</p>
</template>
<style scoped>
.score > div {
    min-height: 108px;
}
@media (prefers-reduced-motion: no-preference) {
    .pace {
        animation: showPace 0.3s ease-out;
    }
    @keyframes showPace {
        from {
            opacity: 0;
            transform: translateY(4px);
        }
    }
}
</style>
