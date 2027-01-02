<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type {
    ResearchMember,
    ResearchTask,
    liveResearchRows,
} from '@/composables/planningBrief';
import {
    balanceOptions,
    balancePrompt,
    balanceAdvice,
} from '@/composables/workloadBalance';
const props = defineProps<{
    rows: ReturnType<typeof liveResearchRows>;
    leader: string;
    team: ResearchMember[];
    months: number;
    limit: number;
    indices: number[];
}>();
const emit = defineEmits<{
    stage: [index: number, patch: Partial<ResearchTask>];
}>();
const panel = ref<HTMLDialogElement>();
const index = ref(0);
const task = computed(() => props.rows[index.value]);
const options = computed(() =>
    balanceOptions(
        props.rows,
        index.value,
        props.leader,
        props.team,
        props.months,
        props.limit,
    ),
);
const prompt = computed(() =>
    balancePrompt(task.value, options.value, props.team, props.limit),
);
const notes = ref(new Map<string, string>());
const reply = ref('');
const message = ref('');
const expanded = ref(false);
const declined = ref<string[]>([]);
const ranked = computed(() => {
    const ids = [...notes.value.keys()];
    const rank = (id: string) =>
        notes.value.has(id) ? ids.indexOf(id) : ids.length;

    return [...options.value].sort((a, b) => rank(a.id) - rank(b.id));
});
function reset() {
    notes.value = new Map();
    reply.value = '';
    message.value = '';
    expanded.value = false;
    declined.value = [];
    panel.value?.scrollTo(0, 0);
}
watch(options, reset);
function open() {
    index.value = props.indices[0];
    reset();
    panel.value?.showModal();
}
async function copy() {
    try {
        await navigator.clipboard.writeText(prompt.value);
        message.value = 'Prompt copied.';
    } catch {
        panel.value?.querySelector('textarea')?.select();
        message.value = 'Copy the selected text.';
    }
}
function review() {
    try {
        notes.value = balanceAdvice(
            reply.value,
            task.value.title,
            options.value,
        );
        expanded.value = false;
        message.value = '';
    } catch {
        message.value =
            'Paste JSON for this task using only the listed option IDs and a short reason for each.';
    }
}
function stage(patch: Partial<ResearchTask>) {
    panel.value?.close();
    emit('stage', index.value, patch);
}
</script>
<template>
    <div>
        <button
            type="button"
            class="w-full rounded-lg bg-teal-800 p-2 font-semibold text-white"
            @click="open"
        >
            Balance workload
        </button>
        <dialog
            ref="panel"
            aria-labelledby="balance-heading"
            class="m-auto max-h-[92dvh] w-[min(94vw,39rem)] rounded-2xl bg-white text-sm text-teal-950 shadow-xl backdrop:bg-slate-950/50"
        >
            <header
                class="sticky top-0 flex items-center justify-between bg-teal-950 p-4 text-white"
            >
                <h2 id="balance-heading" class="font-bold">Balance workload</h2>
                <button
                    type="button"
                    class="rounded border px-2 py-1"
                    @click="panel?.close()"
                >
                    Back to review
                </button>
            </header>
            <div class="space-y-3 p-4">
                <label
                    class="flex items-center justify-between gap-2 text-xs font-semibold"
                    >Task to review<select
                        v-model.number="index"
                        class="rounded border border-teal-300 p-2"
                    >
                        <option v-for="i in indices" :key="i" :value="i">
                            Task {{ i + 1 }}
                        </option>
                    </select></label
                >
                <h3 class="font-bold">{{ task.title }}</h3>
                <p class="text-xs">
                    {{ task.owners?.R || leader }} · Months {{ task.from }}–{{
                        task.to
                    }}
                    · Default R limit {{ limit }}
                </p>
                <template v-if="options.length">
                    <button
                        type="button"
                        class="font-semibold text-teal-800 underline"
                        @click="expanded = !expanded"
                    >
                        {{
                            expanded
                                ? 'Hide AI handoff'
                                : 'Ask AI to rank options'
                        }}
                    </button>
                    <div
                        v-if="expanded"
                        class="space-y-2 rounded-lg bg-teal-50 p-3"
                    >
                        <p class="text-xs">
                            Review the task, dates, codes and roles before
                            sharing with your AI. Nothing is sent automatically.
                        </p>
                        <textarea
                            readonly
                            aria-label="Balancing prompt"
                            :value="prompt"
                            class="h-24 w-full rounded bg-white p-2 text-xs"
                        ></textarea>
                        <button
                            type="button"
                            class="font-semibold underline"
                            @click="copy"
                        >
                            Copy prompt
                        </button>
                        <textarea
                            v-model="reply"
                            maxlength="4000"
                            aria-label="Balancing response"
                            placeholder="Paste AI response (JSON)"
                            class="h-24 w-full rounded bg-white p-2"
                        ></textarea>
                        <button
                            type="button"
                            class="rounded bg-teal-800 px-3 py-2 text-white"
                            @click="review"
                        >
                            Review ranking
                        </button>
                        <p role="status">{{ message }}</p>
                    </div>
                    <p class="text-xs">
                        Each option clears this task’s capacity warning. Preview
                        one change, then save or cancel on the sheet. Check
                        actual capacity before saving.
                    </p>
                    <div
                        v-for="option in ranked"
                        :key="option.id"
                        class="rounded-lg border p-3"
                        :class="
                            notes.has(option.id)
                                ? 'border-teal-300 bg-teal-50'
                                : 'border-slate-200'
                        "
                    >
                        <div class="text-xs font-bold text-teal-700">
                            {{
                                option.patch.owners
                                    ? 'Change Responsible'
                                    : 'Change schedule'
                            }}
                            <span v-if="notes.has(option.id)"
                                >· AI choice
                                {{
                                    [...notes.keys()].indexOf(option.id) + 1
                                }}</span
                            >
                        </div>
                        <p class="my-1 font-bold">{{ option.title }}</p>
                        <p class="text-xs">{{ option.note }}</p>
                        <p
                            v-if="notes.has(option.id)"
                            class="mt-2 wrap-anywhere"
                        >
                            {{ notes.get(option.id) }}
                        </p>
                        <div class="mt-2 flex gap-3 text-xs font-semibold">
                            <button
                                v-if="!declined.includes(option.id)"
                                type="button"
                                class="rounded bg-teal-800 px-3 py-2 text-white"
                                :aria-label="'Preview ' + option.id"
                                @click="stage(option.patch)"
                            >
                                Preview on sheet
                            </button>
                            <button
                                v-if="!declined.includes(option.id)"
                                type="button"
                                :aria-label="'Decline ' + option.id"
                                @click="declined.push(option.id)"
                            >
                                Decline
                            </button>
                            <button
                                v-else
                                type="button"
                                class="py-2"
                                @click="
                                    declined = declined.filter(
                                        (id) => id !== option.id,
                                    )
                                "
                            >
                                Declined · Restore
                            </button>
                        </div>
                    </div></template
                >
                <p v-else>
                    No available change clears the overlap. Check team
                    availability in Manage Team or revise the schedule manually.
                </p>
            </div>
        </dialog>
    </div>
</template>
