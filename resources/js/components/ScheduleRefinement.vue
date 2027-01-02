<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { reviewRows } from '@/composables/proposalReview';
import {
    validateDemoSchedule,
    scheduleSlots,
    monthRange,
    parseChanges,
    refinementPrompt,
} from '@/composables/scheduleRefinement';
import type { Change } from '@/composables/scheduleRefinement';
import example from '../../oppm/flying-bicycle-month-24.json';
import ScheduleImpact from './ScheduleImpact.vue';
const props = defineProps<{
    rows: ReturnType<typeof reviewRows>;
    months: number;
}>();
const emit = defineEmits<{
    approveSplit: [draft: ReturnType<typeof reviewRows>];
    apply: [changes: Change[], reverse: boolean];
}>();
const slots = computed(() => scheduleSlots(props.rows));
const bicycle = computed(
    () =>
        props.months === 36 &&
        slots.value.some(
            (s) =>
                s.id === 'T14' &&
                s.label === example.find((c) => c.id === 'T14')?.label,
        ),
);
const request = ref(
    bicycle.value
        ? 'Move the flying bicycle investor demonstration to Month 24 and revise the preceding tasks accordingly.'
        : '',
);
const response = ref('');
const prompt = computed(() =>
    refinementPrompt(request.value, props.months, slots.value),
);
const changes = ref<Change[]>([]);
const applied = ref<Change[]>([]);
const error = ref('');
const sample = ref(false);
const key = computed(() => JSON.stringify(slots.value));
watch(
    key,
    () => {
        changes.value = [];
        applied.value = [];
        response.value = '';
        error.value = '';
    },
    { flush: 'sync' },
);
watch(
    [request, response],
    () => {
        changes.value = [];
        error.value = '';
    },
    { flush: 'sync' },
);
function propose(useExample: boolean) {
    error.value = '';
    changes.value = [];

    try {
        const source = useExample
            ? JSON.stringify(
                  example.filter((c) => slots.value.some((s) => s.id === c.id)),
              )
            : response.value;
        const proposed = parseChanges(source, slots.value, props.months);

        if (bicycle.value) {
            validateDemoSchedule(slots.value, proposed, request.value);
        }

        changes.value = proposed;
        sample.value = useExample;
    } catch (e) {
        error.value = (e as Error).message;
    }
}
function apply(reverse: boolean) {
    const diff = reverse ? applied.value : changes.value;
    emit('apply', diff, reverse);
    applied.value = reverse ? [] : diff;
    changes.value = [];
}
</script>
<template>
    <details class="mb-4 rounded-lg border border-teal-800/25 bg-white p-3">
        <summary class="cursor-pointer font-semibold text-teal-900">
            Refine the schedule with AI
        </summary>
        <label class="mt-3 block font-medium"
            >What should change?
            <textarea
                v-model="request"
                maxlength="500"
                rows="2"
                class="mt-1 block w-full rounded-lg border border-teal-700/40 p-2"
                placeholder="Move a milestone and revise related dates"
            />
        </label>
        <button
            v-if="
                bicycle &&
                /month\s+24\b/i.test(request) &&
                slots.find((s) => s.id === 'T14')?.before[0] === 35
            "
            type="button"
            class="mt-2 rounded-lg bg-teal-900 px-3 py-2 font-semibold text-white"
            @click="propose(true)"
        >
            Preview Month 24 example
        </button>
        <details class="my-3">
            <summary class="cursor-pointer font-semibold underline">
                Use your own AI agent
            </summary>
            <p class="my-2">
                Copy the request and current schedule to your agent. Review the
                row labels before sharing. Paste its JSON response here.
            </p>
            <textarea
                aria-label="Schedule prompt"
                readonly
                rows="4"
                class="w-full border p-2"
                :value="prompt"
                @focus="($event.target as HTMLTextAreaElement).select()"
            />
            <textarea
                v-model="response"
                aria-label="Schedule response"
                rows="4"
                class="mt-2 w-full border p-2"
            />
            <button
                type="button"
                :disabled="!response.trim() || !request.trim()"
                class="font-semibold underline"
                @click="propose(false)"
            >
                Preview agent response
            </button>
        </details>
        <p role="alert" class="text-red-800">{{ error }}</p>
        <div
            v-if="applied.length"
            role="status"
            class="my-2 rounded bg-teal-50 p-3"
        >
            {{ applied.length }} schedule changes applied to this draft. Item
            decisions are unchanged.
            <button
                type="button"
                class="font-semibold underline"
                @click="apply(true)"
            >
                Undo schedule changes
            </button>
        </div>
        <div v-if="changes.length" class="mt-3">
            <h4 class="text-lg font-bold">
                {{ sample ? 'Month 24 example' : 'Agent proposal' }} · Review
                only
            </h4>
            <p class="mb-2">
                {{ changes.filter((c) => c.group === 'initiatives').length }}
                tasks ·
                {{ changes.filter((c) => c.group === 'risks').length }} risk
                reviews ·
                {{ changes.filter((c) => c.group === 'checkpoints').length }}
                checkpoints · {{ months }}-month horizon unchanged
            </p>
            <ScheduleImpact
                :rows="rows"
                :slots="slots"
                :changes="changes"
                :months="months"
                :bicycle="bicycle"
                @approve-split="emit('approveSplit', $event)"
            />
            <div
                class="grid grid-cols-[1fr_4rem_4rem] gap-2 bg-teal-50 p-2 font-semibold sm:grid-cols-[2fr_5rem_5rem_3fr]"
            >
                <span>Schedule</span><span>Current</span><span>Proposed</span
                ><span class="hidden sm:block">Reason</span>
            </div>
            <div
                v-for="c in changes"
                :key="c.id"
                class="grid grid-cols-[1fr_4rem_4rem] gap-2 border-b p-2 text-sm sm:grid-cols-[2fr_5rem_5rem_3fr]"
            >
                <span class="min-w-0 font-medium wrap-anywhere"
                    >{{ c.id }} · {{ c.label }}</span
                >
                <span>{{ monthRange(c.before) }}</span>
                <strong class="text-teal-900">{{ monthRange(c.after) }}</strong>
                <span
                    class="col-span-3 wrap-anywhere text-slate-600 sm:col-span-1"
                    >{{ c.reason }}</span
                >
            </div>
            <div class="mt-3 flex flex-wrap gap-3">
                <button
                    class="rounded-lg bg-teal-900 px-3 py-2 font-semibold text-white"
                    type="button"
                    @click="apply(false)"
                >
                    Apply changes to draft
                </button>
                <button
                    class="font-semibold underline"
                    type="button"
                    @click="changes = []"
                >
                    Discard proposal
                </button>
            </div>
            <p class="mt-2 text-xs">
                This updates dates only. Review modified items individually
                before Day 0 approval.
            </p>
        </div>
    </details>
</template>
