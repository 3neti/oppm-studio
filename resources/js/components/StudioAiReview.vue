<script setup lang="ts">
import { ChevronRight, Copy } from '@lucide/vue';
import { computed, ref } from 'vue';
import { reviewPacket } from '@/composables/aiReview';
import type { ReviewFinding, ReviewPlan } from '@/composables/aiReview';
import { usePromptCopy } from '@/composables/usePromptCopy';
const props = defineProps<{ plan: ReviewPlan }>();
const findings = defineModel<ReviewFinding[] | null>({ required: true });
const emit = defineEmits<{ open: [finding: ReviewFinding] }>();
const modal = ref<HTMLDialogElement>();
const packet = computed(() => reviewPacket(props.plan));
const { status, preview, text, copyPrompt } = usePromptCopy(
    () => packet.value.prompt,
);
const reply = ref('');
const error = ref('');
function open() {
    status.value = 'ready';
    preview.value = true;
    error.value = '';
    modal.value?.showModal();
}
function review() {
    try {
        findings.value = packet.value.parse(reply.value);
        reply.value = '';
        modal.value?.close();
    } catch (e) {
        error.value = (e as Error).message;
    }
}
</script>
<template>
    <section class="rounded-xl border border-teal-200 bg-teal-50 p-3">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-teal-950">AI Review</h3>
            <button
                class="rounded-md bg-teal-800 px-3 py-2 text-xs font-semibold text-white hover:bg-teal-900"
                @click="open"
            >
                {{ findings ? 'New review' : 'Review with AI' }}
            </button>
        </div>
        <p class="mt-2 text-xs leading-5 text-slate-600">
            {{
                findings
                    ? 'Advisory only. These findings clear on the next plan edit or reload.'
                    : 'Preview a prompt for your AI, then bring its recommendations back here.'
            }}
        </p>
        <template v-if="findings">
            <p v-if="!findings.length" class="mt-2">No findings returned.</p>
            <button
                v-for="(item, i) in findings"
                :key="i"
                class="mt-2 block w-full rounded-lg border border-teal-100 bg-white p-3 text-left text-xs leading-5 break-words hover:border-teal-600"
                @click="emit('open', item)"
            >
                <span
                    class="flex items-center justify-between font-semibold text-teal-800"
                    >{{ item.label }} · {{ item.title
                    }}<ChevronRight class="shrink-0" :size="15"
                /></span>
                <span class="mt-1 block">{{ item.reason }}</span>
                <span class="mt-1 block text-slate-600"
                    ><strong>Suggested action</strong> · {{ item.action }}</span
                >
            </button>
            <button
                class="mt-3 text-xs font-medium text-teal-900"
                @click="findings = null"
            >
                Clear review
            </button>
        </template>
        <dialog
            ref="modal"
            aria-labelledby="review-title"
            class="m-auto w-[580px] max-w-[95vw] rounded-xl p-6 text-sm text-slate-800 shadow-xl backdrop:bg-slate-950/30"
            @keydown.stop
        >
            <div class="flex items-center justify-between">
                <h2 id="review-title" class="text-lg font-semibold">
                    AI Review · Day {{ plan.header.day }}
                </h2>
                <button
                    class="text-xs font-semibold text-teal-800"
                    @click="modal?.close()"
                >
                    Close
                </button>
            </div>
            <p class="mt-2 text-sm font-medium">{{ plan.header.project }}</p>
            <p class="mt-1 text-xs text-slate-600">
                {{ plan.rows.length }} tasks · {{ plan.risks.length }} risks ·
                {{ plan.dashboard.length }} metrics · {{ plan.days }} days
            </p>
            <p
                class="my-4 rounded-lg bg-amber-50 p-3 text-xs leading-5 text-amber-950"
            >
                The prompt includes project text, names, assignments, progress
                and visible financial figures. Check the contents before
                sharing. Studio never sends it to an AI provider.
            </p>
            <h3 class="font-semibold">1. Review the prompt</h3>
            <textarea
                v-if="preview"
                ref="text"
                aria-label="Review prompt"
                readonly
                :value="packet.prompt"
                class="mt-2 h-48 w-full rounded-md border border-slate-300 bg-slate-50 p-3 font-mono text-xs"
            ></textarea>
            <button
                class="mt-2 inline-flex items-center gap-2 rounded-md bg-teal-800 px-3 py-2 text-xs font-semibold text-white"
                @click="copyPrompt"
            >
                <Copy :size="14" />Copy review prompt
            </button>
            <p role="status" class="mt-2 text-xs text-teal-900">
                {{
                    status === 'copied'
                        ? 'Copied. Paste into your AI chat, then bring its JSON reply back here.'
                        : status === 'manual'
                          ? 'Select the prompt and press ⌘C or Ctrl+C.'
                          : 'Use your own AI account.'
                }}
            </p>
            <h3 class="mt-5 border-t border-slate-200 pt-4 font-semibold">
                2. Review the response
            </h3>
            <textarea
                v-model="reply"
                aria-label="AI review response"
                placeholder="Paste the JSON reply here"
                class="mt-2 h-24 w-full rounded-md border border-slate-300 p-3 font-mono text-xs"
                @input="error = ''"
            ></textarea>
            <p v-if="error" role="alert" class="my-2 text-xs text-red-800">
                {{ error }}
            </p>
            <div class="mt-3 flex items-center justify-between gap-3">
                <span class="text-xs text-slate-600"
                    >Suggestions only. Your plan stays unchanged.</span
                ><button
                    :disabled="!reply.trim()"
                    class="shrink-0 rounded-md bg-teal-800 px-3 py-2 text-xs font-semibold text-white disabled:opacity-40"
                    @click="review"
                >
                    Show findings
                </button>
            </div>
        </dialog>
    </section>
</template>
