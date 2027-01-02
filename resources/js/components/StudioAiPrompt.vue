<script setup lang="ts">
import { Check, Copy } from '@lucide/vue';
import { computed } from 'vue';
import {
    authoringPrompt,
    guidePath,
    schemaPath,
} from '@/composables/authoringPrompt';
import { usePromptCopy } from '@/composables/usePromptCopy';

const props = defineProps<{ starter: string }>();
const prompt = computed(() => authoringPrompt(props.starter));
const { status, preview, text, copyPrompt } = usePromptCopy(() => prompt.value);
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
            <a
                :href="guidePath"
                download
                class="text-xs font-semibold text-teal-900 underline underline-offset-2"
                >AI Agent Guide</a
            >
            <a
                :href="schemaPath"
                download
                class="text-xs font-semibold text-teal-900 underline underline-offset-2"
                >YAML schema v1</a
            >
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
