<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { FileDown, FileUp } from '@lucide/vue';
import { ref } from 'vue';
import StudioAiPrompt from '@/components/StudioAiPrompt.vue';
import { exportYaml, importYaml } from '@/routes/studio';

const props = defineProps<{ disabled: boolean; starter: string }>();
const emit = defineEmits<{ imported: [] }>();
const opened = ref(false);
const modal = ref<HTMLDialogElement>();
const picker = ref<HTMLInputElement>();
const yaml = ref('');
const error = ref('');
const busy = ref(false);
const limit = 1048576;
defineExpose({ open });
type Purpose = 'manage' | 'ai' | 'import';
const purpose = ref<Purpose>('manage');
function open(mode: Purpose = 'manage') {
    purpose.value = mode;

    if (picker.value) {
        picker.value.value = '';
    }

    yaml.value = '';
    error.value = '';
    opened.value = true;
    modal.value?.showModal();
}
async function choose(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    yaml.value = '';
    error.value = '';

    if (file.size > limit) {
        error.value = 'Choose a YAML file up to 1 MB.';

        return;
    }

    busy.value = true;

    try {
        yaml.value = await file.text();
    } catch {
        error.value = 'Unable to read this file.';
    } finally {
        busy.value = false;
    }
}
function loadStarter() {
    if (
        yaml.value &&
        !window.confirm('Replace the text in this box with the starter?')
    ) {
        return;
    }

    if (picker.value) {
        picker.value.value = '';
    }

    yaml.value = props.starter;
    error.value = '';
}
function submit() {
    if (new Blob([yaml.value]).size > limit) {
        error.value = 'Choose YAML up to 1 MB.';

        return;
    }

    if (
        !window.confirm(
            'Replace the current session and clear undo and redo? Your saved browser draft will remain available.',
        )
    ) {
        return;
    }

    error.value = '';
    busy.value = true;
    router.post(
        importYaml.url(),
        { yaml: yaml.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                emit('imported');
                modal.value?.close();
                yaml.value = '';
            },
            onError: (errors) => {
                error.value = errors.yaml || 'Unable to import this document.';
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
</script>
<template>
    <div class="shrink-0">
        <button
            class="flex items-center gap-1.5 font-medium text-teal-800 disabled:opacity-40"
            :disabled="disabled || busy"
            @click="open()"
        >
            <FileUp :size="15" />YAML
        </button>
        <dialog
            ref="modal"
            aria-labelledby="yaml-title"
            class="m-auto w-[510px] max-w-[94vw] rounded-xl p-6 text-sm text-slate-800 shadow-xl backdrop:bg-slate-950/30"
            @close="opened = false"
            @keydown.stop
            @cancel="busy && $event.preventDefault()"
        >
            <div class="flex items-center justify-between">
                <h2 id="yaml-title" class="text-lg font-semibold">
                    {{
                        purpose === 'ai'
                            ? 'Create with AI'
                            : purpose === 'import'
                              ? 'Import YAML'
                              : 'OPPM · YAML'
                    }}
                </h2>
                <button
                    class="text-xs font-medium text-teal-800"
                    :disabled="busy"
                    @click="modal?.close()"
                >
                    Close
                </button>
            </div>
            <p v-if="purpose === 'ai'" class="mt-2 text-slate-600">
                Copy the prompt into your AI assistant, describe your project
                and paste the resulting YAML below.
            </p>
            <template v-if="purpose === 'manage'"
                ><p class="mt-2 text-slate-600">
                    Download the current plan and editor state, including hidden
                    notes and metrics. Keep the file private and unchanged for
                    reimport.
                </p>
                <a
                    class="mt-4 inline-flex items-center gap-2 rounded-md bg-teal-800 px-3 py-2 text-xs font-semibold text-white"
                    :href="exportYaml.url()"
                    download
                    ><FileDown :size="15" />Export YAML</a
                > </template
            ><StudioAiPrompt
                v-if="opened && purpose !== 'import'"
                :starter="starter"
            />
            <div class="mt-5 border-t border-slate-200 pt-4">
                <label for="yaml-file" class="font-semibold">Open a plan</label>
                <p class="mt-1 text-xs text-slate-600">
                    Paste YAML or choose a file. You can also open an unchanged
                    Studio export. Import sends up to 1 MB to the server for
                    validation.
                </p>
                <button
                    class="mt-3 text-xs font-semibold text-teal-800"
                    :disabled="busy"
                    @click="loadStarter"
                >
                    Load editable starter
                </button>
                <input
                    ref="picker"
                    id="yaml-file"
                    type="file"
                    accept=".yaml,.yml"
                    class="my-3 block w-full text-xs file:mr-3 file:cursor-pointer file:rounded file:bg-slate-100 file:px-3 file:py-2 file:font-medium"
                    :disabled="busy"
                    @change="choose"
                />
                <textarea
                    v-model="yaml"
                    aria-label="Paste YAML"
                    placeholder="Paste YAML here"
                    spellcheck="false"
                    class="h-36 w-full rounded-md border border-slate-300 p-2 font-mono text-xs"
                    :disabled="busy"
                    @input="error = ''"
                ></textarea>
                <p
                    v-if="error"
                    role="alert"
                    class="mt-2 text-xs break-words text-red-800"
                >
                    {{ error }}
                </p>
                <div class="mt-3 flex justify-end">
                    <button
                        class="rounded-md bg-teal-800 px-3 py-2 text-xs font-semibold text-white disabled:opacity-40"
                        :disabled="busy || !yaml.trim()"
                        @click="submit"
                    >
                        Import YAML
                    </button>
                </div>
            </div>
        </dialog>
    </div>
</template>
