<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { downloadBlob } from '@/composables/organizationProfiles';
import type { PlanningBrief } from '@/composables/planningBrief';
import { interpret } from '@/routes/planning';
const props = defineProps<{
    goal: string;
    config: { instructions: string; model: string | null };
}>();
const emit = defineEmits<{ accept: [brief: PlanningBrief] }>();
type Review = {
    source: string;
    brief: PlanningBrief;
    kind: 'housing' | 'discovery' | 'brief';
    question: string;
    yaml: string;
};
const prompt = computed(
    () =>
        props.config.instructions + '\n' + JSON.stringify({ goal: props.goal }),
);
const message = ref('');
const reply = ref('');
const result = ref<Review>();
const box = ref<HTMLTextAreaElement>();
const busy = ref(false);
const expanded = ref(false);
function clear() {
    result.value = undefined;
    message.value = '';
}
watch(
    () => props.goal,
    () => {
        clear();
        reply.value = '';
    },
);
async function copy() {
    try {
        await navigator.clipboard.writeText(prompt.value);
        message.value = 'Copied. Paste the prompt into your AI assistant.';
    } catch {
        box.value?.select();
        message.value = 'Copy the selected prompt.';
    }
}
async function review(mode: 'connected' | 'external') {
    const goal = props.goal;
    clear();
    busy.value = true;

    try {
        const response = await fetch(interpret.url(), {
            method: 'POST',
            credentials: 'omit',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({
                goal,
                mode,
                ...(mode === 'external' ? { reply: reply.value } : {}),
            }),
            signal: AbortSignal.timeout(35000),
        });
        const data = await response.json();

        if (goal !== props.goal) {
            return;
        }

        if (!response.ok) {
            message.value =
                response.status === 422
                    ? data.message
                    : 'Studio could not interpret this goal. Try again later or continue manually.';

            return;
        }

        result.value = data;
    } catch {
        message.value =
            'Interpretation unavailable. You can still start a planning brief.';
    } finally {
        busy.value = false;
    }
}
function download() {
    if (result.value) {
        downloadBlob(
            new Blob([result.value.yaml], { type: 'application/yaml' }),
            'planning-brief.yaml',
        );
    }
}
</script>
<template>
    <div class="mt-3 text-sm text-teal-950">
        <button
            type="button"
            class="rounded-lg border border-teal-700 px-3 py-2 font-semibold"
            :aria-expanded="expanded"
            @click="expanded = !expanded"
        >
            Interpret with AI {{ expanded ? '−' : '+' }}
        </button>
        <section
            v-if="expanded"
            class="mt-3 space-y-3 rounded-xl border border-teal-800/15 bg-white p-4 sm:p-5"
            aria-label="Goal interpretation"
        >
            <template v-if="!result">
                <h3 class="text-lg font-bold">
                    Turn your sentence into a Planning Brief
                </h3>
                <p>
                    Check the goal for sensitive details before sharing. Studio
                    validates your AI’s reply. Nothing is sent to a model until
                    you choose to share it.
                </p>
                <button
                    v-if="config.model"
                    type="button"
                    class="rounded-lg bg-teal-800 px-3 py-2 font-semibold text-white disabled:opacity-60"
                    :disabled="busy"
                    @click="review('connected')"
                >
                    Send goal to {{ config.model }}
                </button>
                <p class="font-bold">Use your own AI</p>
                <textarea
                    ref="box"
                    aria-label="Interpretation prompt"
                    readonly
                    :value="prompt"
                    class="block h-24 w-full rounded-lg border border-teal-200 bg-teal-50 p-2 text-xs"
                ></textarea>
                <button
                    type="button"
                    class="font-semibold underline"
                    @click="copy"
                >
                    Copy interpretation prompt
                </button>
                <label class="block font-semibold"
                    >AI response (JSON)<textarea
                        v-model="reply"
                        :disabled="busy"
                        maxlength="4096"
                        class="mt-1 block h-24 w-full rounded-lg border border-teal-300 p-2 font-mono text-sm font-normal"
                        placeholder="Paste the JSON from your AI assistant"
                    ></textarea>
                </label>
                <button
                    type="button"
                    class="rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white disabled:opacity-50"
                    :disabled="busy || !reply.trim()"
                    @click="review('external')"
                >
                    Review interpretation
                </button>
                <p role="status">
                    {{ busy ? 'Checking your goal…' : message }}
                </p>
            </template>
            <template v-else>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="min-w-0 space-y-3">
                        <h3
                            class="text-xs font-bold tracking-widest text-teal-700 uppercase"
                        >
                            Your goal
                        </h3>
                        <p class="text-lg font-semibold wrap-anywhere">
                            {{ result.source }}
                        </p>
                        <p
                            v-if="result.kind === 'housing'"
                            class="rounded-lg bg-teal-50 p-3 font-bold text-teal-900"
                        >
                            {{ result.brief.outcome?.target }} housing units ·
                            {{ result.brief.duration?.value }}
                            {{ result.brief.duration?.unit
                            }}{{
                                result.brief.duration?.value === 1 ? '' : 's'
                            }}
                        </p>
                        <p class="font-semibold">
                            {{
                                result.kind === 'housing'
                                    ? 'Next question'
                                    : 'Clarification suggested by your AI'
                            }}
                        </p>
                        <p>{{ result.question }}</p>
                    </div>
                    <div class="min-w-0">
                        <h3
                            class="mb-2 text-xs font-bold tracking-widest text-teal-700 uppercase"
                        >
                            Proposed Planning Brief · YAML
                        </h3>
                        <pre
                            class="rounded-lg bg-teal-950 p-3 text-xs leading-relaxed whitespace-pre-wrap text-teal-50 sm:text-sm"
                            style="overflow-wrap: anywhere"
                            >{{ result.yaml }}</pre
                        >
                    </div>
                </div>
                <p>
                    Check the wording and numbers before continuing. Only the
                    fields shown in the YAML will enter the brief.
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="rounded-lg bg-teal-800 px-3 py-2 font-semibold text-white"
                        @click="emit('accept', result.brief)"
                    >
                        Use this brief
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-teal-700 px-3 py-2 font-semibold"
                        @click="download"
                    >
                        Download brief YAML
                    </button>
                    <button type="button" class="p-2 underline" @click="clear">
                        Revise response
                    </button>
                </div>
            </template>
        </section>
    </div>
</template>
