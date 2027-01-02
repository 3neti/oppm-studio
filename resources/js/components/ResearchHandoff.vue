<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { PlanningBrief } from '@/composables/planningBrief';
import {
    researchPrompt,
    spanLabel,
    followUpPrompt,
    matchesResearchContext,
    briefYaml,
} from '@/composables/planningBrief';
import { assess } from '@/routes/planning';
const props = defineProps<{ brief: PlanningBrief }>();
const emit = defineEmits<{ attach: [brief: PlanningBrief] }>();
const followUp = computed(
    () =>
        !!(
            props.brief.discovery ||
            props.brief.outcome?.completion ||
            props.brief.research ||
            props.brief.evidence ||
            props.brief.checkpoint
        ),
);
const prompt = computed(() =>
    followUp.value
        ? followUpPrompt(props.brief)
        : researchPrompt(props.brief.goal),
);
const history = ref<string[]>([]);
const added = computed(
    () =>
        pending.value?.discovery?.sources.filter(
            (s) =>
                !props.brief.discovery?.sources.some(
                    (old) => old.url === s.url,
                ),
        ) ?? [],
);
const removed = computed(
    () =>
        props.brief.discovery?.sources.filter(
            (s) =>
                !pending.value?.discovery?.sources.some(
                    (next) => next.url === s.url,
                ),
        ) ?? [],
);
const text = ref('');
const pending = ref<PlanningBrief>();
const report = computed(
    () => pending.value?.discovery ?? props.brief.discovery,
);
const horizon = computed(() => (pending.value ?? props.brief).duration);
const state = ref('');
const busy = ref(false);
const promptBox = ref<HTMLTextAreaElement>();
watch(
    () => props.brief,
    (next, old) => {
        if (
            next.discovery &&
            JSON.stringify(old.discovery) !== JSON.stringify(next.discovery)
        ) {
            if (old.discovery) {
                history.value.unshift(briefYaml(old));
            }

            text.value = '';
        }

        pending.value = undefined;
        state.value = '';
    },
);
async function copy() {
    try {
        await navigator.clipboard.writeText(prompt.value);
        state.value = 'Prompt copied.';
    } catch {
        promptBox.value?.select();
        state.value = 'Copy the selected prompt with your device controls.';
    }
}
async function preview() {
    pending.value = undefined;
    const submitted = props.brief;
    busy.value = true;
    state.value = '';

    try {
        const response = await fetch(assess.url(), {
            method: 'POST',
            credentials: 'omit',
            headers: {
                'Content-Type': 'application/yaml',
                Accept: 'application/json',
            },
            body: text.value,
            signal: AbortSignal.timeout(12000),
        });

        if (!response.ok) {
            state.value =
                response.status === 422
                    ? 'Check the YAML fields, citations and quoted dates.'
                    : 'Cannot check the brief right now. Try again.';

            return;
        }

        const result = await response.json();
        const incoming: PlanningBrief = result.brief;

        if (incoming.goal !== props.brief.goal) {
            state.value =
                'This goal differs from your original. Return the exact goal.';

            return;
        }

        if (
            submitted !== props.brief ||
            !incoming.discovery ||
            !matchesResearchContext(props.brief, incoming)
        ) {
            state.value =
                'Keep the confirmed answers, duration and focus unchanged. Use the latest prompt.';

            return;
        }

        if (
            JSON.stringify(incoming.discovery) ===
            JSON.stringify(props.brief.discovery)
        ) {
            state.value = 'This report is already attached.';

            return;
        }

        pending.value = incoming;
    } catch {
        state.value = 'Unable to reach Studio. Try again.';
    } finally {
        busy.value = false;
    }
}
function attach() {
    if (!pending.value) {
        return;
    }

    emit('attach', pending.value);
    pending.value = undefined;
}
</script>
<template>
    <section class="mb-5 min-w-0 border-b border-teal-900/20 pb-4">
        <h2 class="text-lg font-semibold">Research with your AI</h2>
        <p v-if="brief.discovery" class="my-2 text-sm">
            Round {{ history.length + 1 }} ·
            {{ brief.outcome?.completion || 'Outcome open' }}
        </p>
        <details v-if="history.length" class="my-2">
            <summary class="cursor-pointer underline">
                Previous rounds in this tab
            </summary>
            <div v-for="(snapshot, i) in history" :key="i">
                <b>Round {{ history.length - i }}</b>
                <pre class="text-xs break-all whitespace-pre-wrap">{{
                    snapshot
                }}</pre>
            </div>
        </details>
        <details class="mt-2" :open="!brief.discovery && !pending">
            <summary class="cursor-pointer font-semibold">
                {{
                    followUp
                        ? 'Follow-up prompt and YAML'
                        : 'Prompt and YAML handoff'
                }}
            </summary>
            <p class="my-2">
                {{
                    followUp
                        ? 'This prompt includes your saved discovery answers and prior research.'
                        : 'Only the goal goes into the prompt.'
                }}
                Review it before sharing with a browsing agent. Paste its YAML
                here to send it to Studio for checks.
            </p>
            <textarea
                ref="promptBox"
                aria-label="Research prompt"
                readonly
                rows="3"
                class="w-full"
                :value="prompt"
            />
            <button
                type="button"
                class="my-2 font-semibold underline"
                @click="copy"
            >
                {{
                    followUp ? 'Copy follow-up prompt' : 'Copy research prompt'
                }}
            </button>
            <textarea
                v-model="text"
                aria-label="Agent YAML"
                rows="4"
                class="w-full"
                placeholder="Paste agent YAML"
                :disabled="busy"
                @input="
                    pending = undefined;
                    state = '';
                "
            />
            <button
                type="button"
                class="primary my-2"
                :disabled="busy || !text.trim()"
                @click="preview"
            >
                {{ busy ? 'Checking…' : 'Preview research' }}
            </button>
        </details>
        <p role="status">{{ state }}</p>
        <div v-if="report" class="mt-3 space-y-3 wrap-anywhere">
            <p class="font-semibold text-teal-900">
                {{
                    pending
                        ? 'Preview · Not attached'
                        : 'Attached · Review required'
                }}
            </p>
            <div
                v-if="pending && brief.discovery"
                class="rounded-lg bg-teal-50 p-3"
            >
                <strong
                    >Round {{ history.length + 2 }} · Proposed changes</strong
                >
                <p>Previous question · {{ brief.discovery.questions[0] }}</p>
                <p>Next question · {{ report.questions[0] }}</p>
                <p v-for="source in added" :key="source.url">
                    Added · {{ source.title }}
                </p>
                <p v-for="source in removed" :key="source.url">
                    Removed · {{ source.title }}
                </p>
                <details>
                    <summary class="cursor-pointer underline">
                        Compare with current research
                    </summary>
                    <pre class="text-xs break-all whitespace-pre-wrap">{{
                        briefYaml(brief)
                    }}</pre>
                </details>
            </div>
            <p v-if="horizon">Proposed horizon · {{ spanLabel(horizon) }}</p>

            <p>
                Studio checked the structure. Verify the citations and timing
                yourself.
            </p>
            <div v-for="(source, i) in report.sources" :key="i">
                <a
                    :href="source.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-semibold underline"
                    >S{{ i + 1 }} · {{ source.title }}</a
                >
                <p class="text-xs">{{ source.url }} · {{ source.checked }}</p>
                <p>{{ source.finding }}</p>
            </div>
            <div
                v-if="report.tasks?.length"
                class="space-y-2 rounded-lg bg-teal-50 p-3"
            >
                <strong
                    >{{ report.tasks.length }} proposed tasks · Review before
                    use</strong
                >
                <p>Sources inform the tasks. The schedule is an estimate.</p>
                <details
                    v-for="task in report.tasks"
                    :key="task.title"
                    class="border-t border-teal-900/15 pt-2"
                >
                    <summary class="cursor-pointer">
                        <b
                            >M{{ task.start_month }}–{{ task.end_month }} · S{{
                                task.source
                            }}</b
                        >
                        {{ task.title }}
                    </summary>
                    <p class="mt-1">{{ task.rationale }}</p>
                    <p class="text-xs">
                        {{ report.sources[task.source - 1].title }}
                    </p>
                </details>
            </div>
            <p class="rounded-lg bg-amber-50 p-2 text-amber-950">
                {{ report.uncertainty }}
            </p>
            <ol class="list-decimal space-y-1 pl-5">
                <li v-for="question in report.questions" :key="question">
                    {{ question }}
                </li>
            </ol>
            <p>{{ report.reviewer }}</p>
            <div v-if="pending" class="flex flex-wrap gap-3">
                <button type="button" class="primary" @click="attach">
                    {{
                        brief.discovery ? 'Accept follow-up' : 'Attach research'
                    }}
                </button>
                <button
                    type="button"
                    class="underline"
                    @click="pending = undefined"
                >
                    Cancel
                </button>
            </div>
        </div>
    </section>
</template>
