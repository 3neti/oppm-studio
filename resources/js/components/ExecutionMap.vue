<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed } from 'vue';

export type ReviewDay = 1 | 14 | 21;
export type ReviewData = {
    metrics: { current: number; target: number }[];
    reviewDay: number;
    deadline: number;
    decision: string;
};
const props = defineProps<{ reviews: Record<ReviewDay, ReviewData> }>();
const step = defineModel<number>({ required: true });
const day = defineModel<ReviewDay>('day', { required: true });
defineEmits<{ close: [] }>();

const disciplines = [
    ['WIG', 'Focus on the wildly important'],
    ['Lead measures', 'Act on the lead measures'],
    ['Scoreboard', 'Keep a compelling scoreboard'],
    ['Accountability', 'Create a cadence of accountability'],
];

// The interim target and inquiry sample are stated in the store case, not the final goal.
const checkpoint = 40;
const inquiries = 50;
const rate = (count: number) => Math.round((100 * count) / inquiries) + '%';
const lesson = computed(() => {
    const current = props.reviews[day.value];
    const [launch, replies, orders] = current.metrics;
    const opening = day.value === 1;
    const followUp = day.value === 21;
    const [, priorReplies, priorOrders] = props.reviews[14].metrics;
    const left = orders.target - orders.current;
    const days = current.deadline - day.value;
    const pace = (orders.current - priorOrders.current) / 7;
    const gap = checkpoint - orders.current;

    switch (step.value) {
        case 0:
            return {
                score: opening
                    ? `0 → ${orders.target} paid orders`
                    : `${orders.current} of ${orders.target} paid orders`,
                detail: opening
                    ? `Open by Day 7. The goal is ${orders.target} paid orders by Day ${current.deadline} within $5,000. Opening the store is the first milestone.`
                    : `${left} more orders in ${days} days means averaging ${(left / days).toFixed(2)} a day. The $5,000 ceiling still applies. Spending to date is unknown.`,
                evidence: 'Project objective · Paid orders',
                question: opening
                    ? 'What counts as a paid order?'
                    : followUp
                      ? 'Can the store reach its goal in the remaining nine days?'
                      : 'How many orders must the team win each day?',
            };
        case 1:
            return {
                score: opening
                    ? `Aim for ${rate(replies.target)}`
                    : followUp
                      ? `${rate(priorReplies.current)} → ${rate(replies.current)}`
                      : `${rate(replies.current)} vs ${rate(replies.target)}`,
                detail: opening
                    ? `Ben will track same-day replies. The target is ${replies.target} of every ${inquiries} qualified inquiries. There is no response sample yet.`
                    : followUp
                      ? `Ben covered afternoons on Days 15–21. The team answered ${replies.current} of ${inquiries} inquiries the same day, meeting the target. This alone cannot explain the change in orders.`
                      : `On Days 8–14, the team replied the same day to ${replies.current} of ${inquiries} qualified inquiries. That’s ${replies.target - replies.current} replies short of target. Nobody covers afternoons.`,
                evidence: opening
                    ? 'Task 9 · Same day / 50 · Follow-up'
                    : 'Tasks 9 and 12 · Same day / 50 · Follow-up',
                question: opening
                    ? 'How will Ben record a same-day reply?'
                    : followUp
                      ? 'What still stops customers from completing checkout?'
                      : 'Who could cover the afternoon inbox?',
            };
        case 2:
            return {
                score: opening
                    ? `${checkpoint} orders by Day 14`
                    : followUp
                      ? `About ${Math.round(orders.current + pace * days)} at this pace`
                      : `${gap} orders behind`,
                detail: opening
                    ? `The team starts at zero. Complete ${launch.target} launch tasks by Day 7, then compare paid orders with the first checkpoint. It’s too early to call a trend.`
                    : followUp
                      ? `Orders rose from ${priorOrders.current} to ${orders.current}. Last week averaged ${pace.toFixed(1)} a day. The next ${days} days need ${(left / days).toFixed(1)} a day. The estimate assumes last week’s pace continues.`
                      : `All ${launch.current} launch tasks are complete. The store has ${orders.current} paid orders against ${checkpoint} planned today. It needs ${left} more in ${days} days.`,
                evidence: opening
                    ? 'Dashboard · Progress · Decision'
                    : followUp
                      ? 'Dashboard · Progress · Forecast'
                      : 'Dashboard · Progress',
                question: opening
                    ? 'What will tell us the launch is working?'
                    : followUp
                      ? 'What could close the gap before Day 30?'
                      : 'Is completing the launch enough to reach the goal?',
            };
        default:
            return {
                score: `${followUp ? 'Report' : 'Review'} on Day ${current.reviewDay}`,
                detail: current.decision,
                evidence: opening
                    ? 'Tasks 10–11 · Risk C · Decision'
                    : followUp
                      ? 'Task 14 · Risk B · Decision'
                      : 'Tasks 12–13 · Risk A · Decision',
                question: opening
                    ? 'What numbers will Ana and Dan bring to the first review?'
                    : followUp
                      ? 'What evidence of failed payments will Ana and Cara bring back?'
                      : 'Did Ben cover the shift, and did orders improve?',
            };
    }
});
</script>
<template>
    <aside
        id="execution-map"
        aria-label="Execution Map"
        class="shrink-0 overflow-y-auto border-teal-900/15 bg-[#f5faf7] p-3 text-[#123d35] max-lg:max-h-[40%] max-lg:border-t lg:w-80 lg:border-l lg:p-5"
    >
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold">Execution Map</h2>
            <button
                aria-label="Close Execution Map"
                class="grid size-10 cursor-pointer place-items-center rounded-full hover:bg-teal-100"
                @click="$emit('close')"
            >
                <X :size="18" />
            </button>
        </div>
        <p class="text-xs text-teal-800">
            Learn · The First 100 Orders · Simulation
        </p>
        <div
            role="group"
            aria-label="Review day"
            class="mt-3 grid grid-cols-3 gap-1 rounded-lg bg-teal-900/10 p-1"
        >
            <button
                v-for="date in [1, 14, 21] as const"
                :key="date"
                :aria-pressed="date === day"
                class="min-h-10 cursor-pointer rounded-md font-semibold hover:bg-white/60 aria-pressed:bg-white aria-pressed:text-teal-900 aria-pressed:shadow-sm"
                @click="day = date"
            >
                Day {{ date }}
            </button>
        </div>
        <div
            role="group"
            aria-label="Four disciplines"
            class="my-3 grid grid-cols-2 gap-1 sm:grid-cols-4 lg:grid-cols-1"
        >
            <button
                v-for="([label], i) in disciplines"
                :key="label"
                :aria-pressed="step === i"
                class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg px-2 text-left font-semibold hover:bg-teal-100 aria-pressed:bg-teal-800 aria-pressed:text-white"
                @click="step = i"
            >
                <span
                    class="grid size-6 shrink-0 place-items-center rounded-full border border-current text-xs"
                    >{{ i + 1 }}</span
                >{{ label }}
            </button>
        </div>
        <section
            aria-live="polite"
            aria-atomic="true"
            class="border-t border-teal-900/20 pt-3"
        >
            <h3 class="font-semibold text-teal-800">
                <span class="sr-only">Day {{ day }} · </span>
                {{ disciplines[step][1] }}
            </h3>
            <p class="my-2 font-serif text-2xl tracking-tight lg:text-3xl">
                {{ lesson.score }}
            </p>
            <p class="text-sm leading-relaxed">{{ lesson.detail }}</p>
            <p class="my-3 text-xs font-semibold text-teal-800">
                {{ lesson.evidence }}
            </p>
            <p class="rounded-lg bg-[#deeee7] p-3 font-semibold">
                {{ lesson.question }}
            </p>
        </section>
        <p class="mt-4 text-xs text-slate-600">
            Inspired by FranklinCovey’s The 4 Disciplines of Execution. An
            independent OPPM Studio guide.
        </p>
    </aside>
</template>
