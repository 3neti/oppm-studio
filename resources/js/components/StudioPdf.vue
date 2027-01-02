<script setup lang="ts">
import { ArrowUpRight, Download, FileText, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ProfilePdfLink from '@/components/ProfilePdfLink.vue';
import ProfilePicker from '@/components/ProfilePicker.vue';
import type { RecoveryMark } from '@/composables/recoverySheet';
import { pdf } from '@/routes/studio';

const props = defineProps<{
    project: string;
    recovery?: RecoveryMark[];
    reviewDate?: string;
    name: string;
    revision: string;
    disabled: boolean;
}>();
const modal = ref<HTMLDialogElement>();
const size = ref<'A4' | 'A3'>('A4');
const appearance = ref<'color' | 'monochrome'>('color');
const sizes = [
    { id: 'A4', dimensions: '297 × 210 mm' },
    { id: 'A3', dimensions: '420 × 297 mm' },
] as const;
const styles = [
    {
        id: 'color',
        label: 'Full color',
        colors: ['#1fa036', '#e8a728', '#b7422e'],
    },
    {
        id: 'monochrome',
        label: 'Monochrome',
        colors: ['#7d7d7d', '#a5a5a5', '#2a2a2a'],
    },
] as const;
const suggested = computed(() =>
    [props.name, size.value, appearance.value].join('-'),
);
const filename = ref(suggested.value);
watch(suggested, (value, old) => {
    if (filename.value === old) {
        filename.value = value;
    }
});
watch(
    () => props.name,
    () => {
        filename.value = suggested.value;
    },
);
const valid = computed(() =>
    /^[a-zA-Z0-9][a-zA-Z0-9 _-]{0,119}$/.test(filename.value.trim()),
);
function url(download: boolean) {
    return pdf.url({
        query: {
            size: size.value,
            appearance: appearance.value,
            revision: props.revision,
            filename: filename.value.trim(),
            download: download ? 1 : 0,
        },
    });
}
</script>
<template>
    <div class="ml-auto shrink-0 sm:ml-0">
        <button
            class="flex items-center gap-2 rounded-lg bg-[#096758] px-3.5 py-2 font-semibold text-white hover:bg-teal-900 disabled:opacity-50"
            :disabled="disabled"
            @click="modal?.showModal()"
        >
            <FileText :size="16" />Export PDF
        </button>
        <dialog
            ref="modal"
            aria-labelledby="pdf-title"
            class="m-auto w-[500px] max-w-[95vw] rounded-xl bg-white p-6 text-sm text-slate-800 shadow-xl backdrop:bg-slate-950/30"
            @keydown.stop
        >
            <div class="flex items-center justify-between">
                <h2 id="pdf-title" class="text-lg font-semibold">Export PDF</h2>
                <button
                    aria-label="Close PDF export"
                    class="rounded p-1 hover:bg-slate-100"
                    @click="modal?.close()"
                >
                    <X :size="18" />
                </button>
            </div>
            <p class="mt-1 text-xs text-slate-600">{{ project }}</p>
            <ProfilePicker />
            <fieldset class="mt-5">
                <legend class="mb-2 font-semibold">
                    Paper size
                    <span class="ml-1 text-xs font-normal text-slate-500"
                        >Landscape · 1 page</span
                    >
                </legend>
                <div class="grid grid-cols-2 gap-2">
                    <label
                        v-for="option in sizes"
                        :key="option.id"
                        class="flex cursor-pointer items-center gap-2 rounded-lg border p-3 has-checked:border-teal-700 has-checked:bg-teal-50"
                    >
                        <input
                            v-model="size"
                            type="radio"
                            name="paper-size"
                            :aria-label="option.id"
                            :value="option.id"
                            class="accent-teal-800"
                        />
                        <span
                            ><strong>{{ option.id }}</strong
                            ><span class="block text-xs text-slate-600">{{
                                option.dimensions
                            }}</span></span
                        >
                    </label>
                </div>
            </fieldset>
            <fieldset class="mt-5">
                <legend class="mb-2 font-semibold">Appearance</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label
                        v-for="style in styles"
                        :key="style.id"
                        class="flex cursor-pointer items-center gap-2 rounded-lg border p-3 has-checked:border-teal-700 has-checked:bg-teal-50"
                    >
                        <input
                            v-model="appearance"
                            type="radio"
                            name="appearance"
                            :value="style.id"
                            class="accent-teal-800"
                        />
                        <span class="font-medium">{{ style.label }}</span>
                        <span class="ml-auto flex gap-0.5" aria-hidden="true"
                            ><i
                                v-for="tone in style.colors"
                                :key="tone"
                                class="h-3 w-2 rounded-sm"
                                :style="{ backgroundColor: tone }"
                            ></i
                        ></span>
                    </label>
                </div>
            </fieldset>
            <div class="mt-5 flex justify-between">
                <label for="pdf-name" class="font-semibold">Filename</label>
                <button
                    v-if="filename !== suggested"
                    class="text-xs text-teal-800"
                    @click="filename = suggested"
                >
                    Use suggested name
                </button>
            </div>
            <div
                class="mt-2 flex items-center rounded-md border border-slate-300 focus-within:ring-2 focus-within:ring-teal-700"
            >
                <input
                    id="pdf-name"
                    v-model="filename"
                    :aria-invalid="!valid"
                    maxlength="120"
                    class="min-w-0 flex-1 px-3 py-2 text-[13px] outline-none"
                />
                <span class="border-l px-3 text-slate-500">.pdf</span>
            </div>
            <p v-if="!valid" role="alert" class="mt-2 text-xs text-red-800">
                Start with a letter or number. Use English letters, numbers,
                spaces, underscores or hyphens.
            </p>
            <p
                class="my-5 rounded-lg bg-slate-100 p-3 text-xs leading-5 text-slate-600"
            >
                Studio generates the PDF on the server from your applied
                changes.
                <span v-if="recovery?.length"
                    >This browser adds the saved engineering recovery to this
                    export.</span
                >
                Preview opens the full page in a new tab.
            </p>
            <div class="flex flex-wrap justify-end gap-2">
                <ProfilePdfLink
                    :recovery="recovery"
                    :project="project"
                    :review-date="reviewDate"
                    preview
                    :href="valid ? url(false) : undefined"
                    :aria-disabled="!valid"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg border border-teal-700 px-3 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-50 aria-disabled:opacity-40"
                    >Preview PDF <ArrowUpRight :size="15"
                /></ProfilePdfLink>
                <ProfilePdfLink
                    :recovery="recovery"
                    :project="project"
                    :review-date="reviewDate"
                    :href="valid ? url(true) : undefined"
                    :aria-disabled="!valid"
                    download
                    class="inline-flex flex-wrap items-center gap-2 rounded-lg bg-teal-800 px-3 py-2 text-xs font-semibold text-white hover:bg-teal-900 aria-disabled:opacity-40"
                    ><Download :size="15" />Download PDF</ProfilePdfLink
                >
            </div>
        </dialog>
    </div>
</template>
