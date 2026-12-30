import { nextTick, ref } from 'vue';
export function usePromptCopy(prompt: () => string) {
    const status = ref<'ready' | 'copied' | 'manual'>('ready');
    const preview = ref(false);
    const text = ref<HTMLTextAreaElement>();
    async function copyPrompt() {
        if (navigator.clipboard?.writeText) {
            try {
                await navigator.clipboard.writeText(prompt());
                status.value = 'copied';

                return;
            } catch {
                // Leave the prompt selectable when clipboard permissions are denied.
                status.value = 'manual';
            }
        } else {
            const wasVisible = preview.value;
            preview.value = true;
            await nextTick();
            text.value?.select();

            try {
                if (document.execCommand('copy')) {
                    status.value = 'copied';
                    preview.value = wasVisible;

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

    return { status, preview, text, copyPrompt };
}
