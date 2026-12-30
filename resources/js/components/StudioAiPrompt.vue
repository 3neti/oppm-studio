<script setup lang="ts">
import { Check, Copy } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';

const props = defineProps<{ starter: string }>();
const status = ref<'ready' | 'copied' | 'manual'>('ready');
const preview = ref(false);
const text = ref<HTMLTextAreaElement>();
const prompt = computed(
    () => `Help me build a one-page project plan for OPPM Studio. Ask for my project brief if I have not supplied one. Clarify missing decisions about the goal, lead, time frame, tasks, roles, risks, targets and actual progress. Propose a schedule and assignments for review when needed. Get my approval for assumptions before generating the final plan. Never invent completed work, funding or commitments.

Return the final plan as raw YAML only, starting with oppm: on its own line. No Markdown fences, signatures, Studio metadata, aliases or additional fields. Follow the fictional example below for structure only. Replace its contents with my project. Quote ambiguous strings and keep numbers and booleans unquoted.

- header: project up to 64 characters, project_leader 36, wig.text 180. Use date "Day D of N" with 1 <= D <= N.
- timeline: unit day, relative true, periods N from 1 to 36. Optional stage_bands use distinct single days with start equal to end and labels up to 10 characters.
- key_results: 1–6 objectives with unique IDs like G1. Limit short_label to 24 characters and target to 48 characters of text.
- stakeholders: 1–8 roles. Use unique codes starting with an uppercase letter, up to 3 uppercase letters or digits total. Names up to 24 characters.
- initiatives: 1–22 tasks. Title up to 100 characters. Use inclusive integer start and end within 1..N, at least one existing objective ID in key_results and a nonempty raci map. Include only confirmed, distinct workdays within each task in completed_periods. Omit it if none. Studio derives objective completion. Optional on_hold is boolean. Optional tor_references has 1–2 strings up to 80 characters each.
- risks: optional, up to 6. Use unique single uppercase letter IDs, title up to 65 characters, status immediate, pending or resolved, target_or_threshold up to 110 characters and a nonempty raci map. Optional review_day must be within 1..N. Map existing objective IDs to direct or indirect in objective_impact.
- Use existing role codes only in raci. Values are R, A, A/R, C or I.
- dashboard: 1–4 metrics with unique labels up to 18 characters. Use integer current >= 0 and target >= 1, both <= 999999999. For USD add currency: true.
- summary: optional Progress note up to 100 characters plus up to three other notes of 160 characters each. Studio supplies progress counts. Use short alphabetic headings up to 12 characters. Avoid Startup and Risk headings, braces and line breaks.

Example only
${props.starter.trim()}`,
);
async function copyPrompt() {
    if (navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(prompt.value);
            status.value = 'copied';

            return;
        } catch {
            // Leave the prompt selectable when clipboard permissions are denied.
            status.value = 'manual';
        }
    } else {
        preview.value = true;
        await nextTick();
        text.value?.select();

        try {
            if (document.execCommand('copy')) {
                status.value = 'copied';
                preview.value = false;

                return;
            }
        } catch {
            // Older browsers may also disable the legacy copy command.
        }

        status.value = 'manual';
    }

    preview.value = true;
    await nextTick();
    text.value?.focus();
    text.value?.select();
}
</script>
<template>
    <section class="mt-4 rounded-lg border border-teal-200 bg-teal-50 p-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-md bg-teal-800 px-3 py-2 text-xs font-semibold text-white hover:bg-teal-900"
                @click="copyPrompt"
            >
                <Check v-if="status === 'copied'" :size="14" /><Copy
                    v-else
                    :size="14"
                />Copy AI Prompt
            </button>
            <button
                type="button"
                class="text-xs font-semibold text-teal-900"
                :aria-expanded="preview"
                @click="preview = !preview"
            >
                {{ preview ? 'Hide prompt' : 'View prompt' }}
            </button>
        </div>
        <p class="mt-2 text-xs leading-5 text-teal-950" role="status">
            <template v-if="status === 'copied'"
                >Copied. Paste into your AI chat, add your project brief, then
                review and paste the returned YAML below.</template
            >
            <template v-else-if="status === 'manual'"
                >Automatic copy unavailable. Select the prompt and press ⌘C or
                Ctrl+C, then paste it into your AI chat.</template
            >
            <template v-else
                >Copy the format rules and a fictional example for your AI. Your
                open plan stays out of the prompt.</template
            >
        </p>
        <textarea
            v-if="preview"
            ref="text"
            aria-label="AI prompt"
            readonly
            :value="prompt"
            class="mt-2 h-36 w-full rounded-md border border-teal-200 bg-white p-2 font-mono text-xs"
            @focus="text?.select()"
        ></textarea>
    </section>
</template>
