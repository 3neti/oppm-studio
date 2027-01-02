<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { designTradeoffs } from '@/composables/designTradeoffs';
const props = defineProps<{
    model: NonNullable<ReturnType<typeof designTradeoffs>>;
    capacity: number;
}>();
const priority = ref('');
const options = computed(() => [
    {
        name: 'Keep uniform staffing',
        month: 24,
        peak: props.model.even,
        detail: 'Keep the same staffing rate throughout each task.',
    },
    {
        name: 'Rebalance the team',
        month: 24,
        peak: props.model.leveled,
        detail: 'Keep scope and dates. Shift effort between development and evidence.',
    },
    {
        name: 'Keep original dates',
        month: props.model.prior,
        peak: props.model.original,
        detail: 'Retain the original review windows and show investors the prototype later.',
    },
]);
const fmt = (n: number) => Number(n.toFixed(2));
const answer = ref('');
watch(priority, () => {
    answer.value = '';
});
const handoff = computed(
    () =>
        `Review the flying bicycle investor demonstration in Month 24. Maximum ${props.capacity} design FTE, no overtime or budget increase. Original demo M${props.model.prior}. Uniform peak ${fmt(props.model.even)} FTE. Rebalanced peak ${fmt(props.model.leveled)} FTE. Modeled development and evidence split by month (FTE) ${JSON.stringify(props.model.phases)}. My flexibility is ${priority.value}. My answer is ${JSON.stringify(answer.value.trim())}. Compare alternatives, identify missing costs and dependencies and ask the next question. Preserve required evidence, independent review and clearance before rehearsal and demonstration. Do not assume feasibility, change dates or authorize spending.`,
);
</script>
<template>
    <section
        aria-label="Design trade-offs"
        class="mt-3 space-y-3 rounded-xl bg-slate-100 p-3 text-slate-900"
    >
        <h5 class="font-bold">Can we still demonstrate in Month 24?</h5>
        <p>{{ capacity }} design FTE · No budget increase · No overtime</p>
        <div class="grid gap-2 lg:grid-cols-3">
            <div
                v-for="option in options"
                :key="option.name"
                class="rounded-lg bg-white p-3"
            >
                <strong>{{ option.name }}</strong>
                <p
                    class="my-1 font-semibold"
                    :class="
                        option.peak > capacity
                            ? 'text-amber-900'
                            : 'text-teal-800'
                    "
                >
                    M{{ option.month }} · {{ fmt(option.peak) }} peak FTE ·
                    {{
                        option.peak > capacity
                            ? 'Over capacity'
                            : 'Fits design capacity'
                    }}
                </p>
                {{ option.detail }}
            </div>
        </div>
        <p>
            Development and documentation need
            {{ model.effort }} engineer-months. You have
            {{ fmt(model.available) }} across M{{ model.start }}–{{
                model.last
            }}.
        </p>
        <div v-if="model.leveled <= capacity" class="rounded-lg bg-white p-3">
            <strong>Proposed split · FTE per month</strong>
            <div
                v-for="phase in model.phases"
                :key="phase.months[0]"
                class="flex flex-wrap justify-between gap-2 border-b border-slate-200 py-1"
            >
                <span>M{{ phase.months.join('–') }}</span
                ><span>{{ fmt(phase.dev) }} development</span
                ><span>{{ fmt(phase.docs) }} evidence</span>
            </div>
        </div>
        <p>
            All options keep modeled design effort constant. Confirm existing
            funding for review, rehearsal and venue costs. Extra spending is
            excluded. Clearance remains mandatory.
        </p>
        <strong>What can move?</strong>
        <div class="flex flex-wrap gap-2">
            <button
                v-for="choice in [
                    'Staffing split',
                    'Demo date',
                    'Optional scope',
                ]"
                :key="choice"
                type="button"
                :aria-pressed="priority === choice"
                class="rounded-lg border border-teal-800 px-3 py-2 aria-pressed:bg-teal-900 aria-pressed:text-white"
                @click="priority = choice"
            >
                {{ choice }}
            </button>
        </div>
        <p aria-live="polite" class="font-medium text-teal-900">
            <template v-if="priority === 'Staffing split'">{{
                model.leveled <= capacity
                    ? 'Can the engineers share development and documentation at these rates? Confirm the handoff before applying dates.'
                    : 'This split exceeds capacity. Revisit scope or timing.'
            }}</template>
            <template v-else-if="priority === 'Demo date'"
                >Discard the proposal to retain M{{ model.prior }}. Would
                investors accept an interim progress review in M24?</template
            >
            <template v-else-if="priority === 'Optional scope'"
                >Which nonessential features could wait until after the demo?
                Estimate the effort saved before revising scope. Preserve
                required evidence, review and clearance.</template
            >
        </p>
        <div v-if="priority" class="space-y-2">
            <label class="block"
                >Your answer
                <textarea
                    v-model="answer"
                    class="block w-full rounded-lg border bg-white p-2"
                    rows="2"
                    maxlength="1000"
                />
            </label>
            <label v-if="answer.trim()" class="block"
                >Follow-up prompt for your AI agent
                <textarea
                    readonly
                    :value="handoff"
                    rows="4"
                    class="block w-full rounded-lg border bg-white p-2"
                    @focus="($event.target as HTMLTextAreaElement).select()"
                />
            </label>
        </div>
        <p class="text-xs">
            Planning comparison only. Applying dates does not assign staff or
            authorize spending.
        </p>
    </section>
</template>
