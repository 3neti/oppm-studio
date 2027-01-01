<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BoardDecision } from '@/components/BoardDecisions.vue';
import ExecutionExceptions from '@/components/ExecutionExceptions.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import ExecutionScoreboard from '@/components/ExecutionScoreboard.vue';
import type { ExceptionItem } from '@/composables/executionExceptions';
import {
    meetingDraft,
    meetingPriorities,
} from '@/composables/executionMeeting';
import type { ScoreRow } from '@/composables/executionScoreboard';
const props = defineProps<{
    rows: ScoreRow[];
    items: ExceptionItem[];
    source: string;
    cutoff: string;
    wig: string;
    last?: WeeklyReview;
    actions: BoardDecision[];
    storeDay?: number;
    decision?: string;
    active: boolean;
}>();
defineEmits<{ draft: [value: { owner: string; action: string }] }>();
const steps = ['WIG', 'Exceptions', 'Follow-up', 'Commit'];
const step = ref(0);
const priorities = computed(() => meetingPriorities(props.items));
const selected = ref(0);
const draft = computed(() =>
    meetingDraft(
        priorities.value[selected.value],
        props.storeDay,
        props.actions[0],
    ),
);
</script>
<template>
    <section aria-label="Weekly execution meeting" class="space-y-3 text-sm">
        <header class="rounded-lg bg-teal-950 p-3 text-white">
            <p class="text-xs text-teal-100">
                {{ active ? 'Weekly meeting' : 'Rehearsal only' }} ·
                {{ cutoff }}
            </p>
            <h4 class="mt-1 font-serif text-xl">
                {{
                    [
                        'Are we on track?',
                        'What needs intervention?',
                        'Did we keep our word?',
                        'What will we deliver?',
                    ][step]
                }}
            </h4>
        </header>
        <nav aria-label="Meeting agenda" class="grid grid-cols-4 gap-1 text-xs">
            <button
                v-for="(title, i) in steps"
                :key="title"
                type="button"
                class="min-h-10 cursor-pointer rounded border border-teal-800/30 font-semibold aria-pressed:bg-teal-800 aria-pressed:text-white"
                :aria-pressed="step === i"
                @click="step = i"
            >
                {{ title }}
            </button>
        </nav>
        <div aria-live="polite">
            <template v-if="step === 0">
                <p class="font-semibold">{{ wig }}</p>
                <ExecutionScoreboard
                    :rows="rows"
                    :cutoff="cutoff"
                    :source="source"
                />
            </template>
            <ExecutionExceptions
                v-else-if="step === 1"
                :items="items"
                :cutoff="cutoff"
            />
            <div v-else-if="step === 2" class="space-y-2">
                <p v-if="last?.commitments.length" class="font-semibold">
                    Commitments due {{ last.next }}
                </p>
                <p v-for="(c, i) in last?.commitments" :key="i">
                    <strong>{{ c.owner }}</strong> · {{ c.action }}
                </p>
                <p v-if="!last?.commitments.length">
                    No prior weekly commitments recorded.
                </p>
                <p v-if="actions.length" class="font-semibold">
                    Open board actions
                </p>
                <p
                    v-for="item in actions"
                    :key="item.id"
                    class="rounded-lg bg-white p-2"
                >
                    <strong>{{ item.owner }} · due {{ item.due }}</strong
                    ><br />{{ item.action }}
                </p>
                <p v-if="storeDay === 21">
                    Ask Ben whether afternoon coverage was delivered. The reply
                    rate alone cannot confirm it.
                </p>
                <p v-if="decision" class="rounded-lg bg-teal-50 p-2">
                    {{ decision }}
                </p>
                <p v-if="active" class="text-xs">
                    Record outcomes in the weekly review before saving.
                </p>
            </div>
            <div v-else class="space-y-3">
                <label v-if="priorities.length" class="block font-semibold"
                    >Meeting priority
                    <select
                        v-model.number="selected"
                        class="mt-1 w-full rounded-lg border bg-white p-2"
                    >
                        <option
                            v-for="(item, i) in priorities"
                            :key="i"
                            :value="i"
                        >
                            {{ item.label }} · {{ item.kind }}
                        </option>
                    </select></label
                >
                <p v-if="decision">{{ decision }}</p>
                <div class="rounded-lg border border-teal-800/20 bg-white p-3">
                    <p class="text-xs font-bold text-teal-800 uppercase">
                        Proposed commitment
                    </p>
                    <strong>{{
                        draft.owner || 'Assign an owner in review'
                    }}</strong>
                    <p>
                        {{
                            draft.action ||
                            'Choose a deliverable for the next review.'
                        }}
                    </p>
                </div>
                <template v-if="active">
                    <p class="text-xs">
                        Confirm the owner and next review date before saving.
                        Existing board deadlines stay in force.
                    </p>
                    <button
                        type="button"
                        class="w-full cursor-pointer rounded-lg bg-teal-800 p-3 font-semibold text-white"
                        @click="$emit('draft', draft)"
                    >
                        Continue to weekly review
                    </button>
                </template>
                <p v-else class="text-xs">
                    Open this day as the active demo to record commitments. This
                    rehearsal leaves your current plan unchanged.
                </p>
            </div>
        </div>
        <button
            v-if="step < 3"
            type="button"
            class="w-full cursor-pointer rounded-lg border border-teal-700 p-2 font-bold text-teal-900"
            @click="step++"
        >
            Next · {{ steps[step + 1] }} →
        </button>
    </section>
</template>
