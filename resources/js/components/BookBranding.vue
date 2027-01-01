<script setup lang="ts">
import { ref } from 'vue';
import { documentReference } from '@/composables/documentReference';
import type { OrganizationProfile } from '@/composables/organizationProfiles';
import {
    profiles,
    saveProfile,
    exportProfile,
    exporting,
    profileError,
} from '@/composables/organizationProfiles';
import { pdf } from '@/routes/studio';
const props = defineProps<{
    project?: string;
    from?: string;
    to?: string;
    revision?: string;
    initial?: OrganizationProfile;
}>();
const emit = defineEmits<{ saved: [] }>();
const name = ref(props.initial?.organization ?? '');
const classification = ref(props.initial?.classification ?? 'Confidential');
const reference = ref(props.initial?.reference ?? '');
const color = ref(props.initial?.color ?? '#096758');
const preview = ref(props.initial?.logo ?? '');
const error = ref('');
const busy = ref(false);
const fileInput = ref<HTMLInputElement>();
function removeLogo() {
    preview.value = '';

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}
async function showLogo(event: Event) {
    error.value = '';
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    busy.value = true;

    try {
        if (
            file.size > 524288 ||
            !['image/png', 'image/jpeg'].includes(file.type)
        ) {
            throw new Error();
        }

        const data = await new Promise<string>((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result));
            reader.onerror = reject;
            reader.readAsDataURL(file);
        });
        const img = new Image();
        img.src = data;
        await img.decode();

        if (img.naturalHeight > 2000 || img.naturalWidth > 2000) {
            throw new Error();
        }

        preview.value = data;
    } catch {
        removeLogo();
        error.value =
            'Choose a PNG or JPEG up to 512 KB and 2,000 × 2,000 pixels.';
    } finally {
        busy.value = false;
    }
}
async function download(event: SubmitEvent) {
    if (busy.value) {
        return;
    }

    const data = {
        organization: name.value.trim(),
        color: color.value,
        classification: classification.value,
        reference: reference.value.trim(),
        logo: preview.value,
    };
    error.value = '';

    if (
        props.from &&
        (event.submitter as HTMLButtonElement)?.value === 'once'
    ) {
        await exportProfile(
            pdf.url({
                query: {
                    book_from: props.from,
                    book_to: props.to,
                    revision: props.revision,
                },
            }),
            {
                ...data,
                reference:
                    data.reference ||
                    documentReference(
                        data.organization,
                        props.project ?? '',
                        new URLSearchParams({
                            book_from: props.from,
                            book_to: props.to ?? '',
                        }),
                    ),
            },
        );
        error.value = profileError.value;

        return;
    }

    if (
        data.organization !== props.initial?.organization &&
        profiles.value.some(
            (item) => item.organization === data.organization,
        ) &&
        !window.confirm('Replace this saved organization profile?')
    ) {
        return;
    }

    busy.value = true;

    try {
        if (await saveProfile(data)) {
            emit('saved');
        }
    } catch {
        error.value = 'Check the organization name, reference and logo.';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <form @submit.prevent="download">
        <div
            class="flex items-center gap-4 rounded-lg p-4 text-white"
            :style="{
                background: 'color-mix(in srgb, ' + color + ' 36%, black)',
                borderTop: '5px solid ' + color,
            }"
        >
            <img
                v-if="preview"
                alt="Organization logo"
                :src="preview"
                class="max-h-16 max-w-28 object-contain"
            />
            <div class="min-w-0 wrap-anywhere">
                <strong class="text-lg">{{
                    name || 'Organization name'
                }}</strong>
                <p class="text-xs">
                    {{ classification }} ·
                    {{ reference || 'Automatic reference' }}
                </p>
            </div>
        </div>
        <fieldset
            class="my-3 grid gap-3 text-xs font-semibold sm:grid-cols-2"
            :disabled="busy"
        >
            <label
                >Organization name<input
                    name="organization"
                    v-model="name"
                    maxlength="48"
                    required
            /></label>
            <label
                >Fixed reference (leave blank for automatic)<input
                    name="reference"
                    v-model="reference"
                    maxlength="32"
                    placeholder="Automatic"
            /></label>
            <label
                >Classification<select
                    name="classification"
                    v-model="classification"
                >
                    <option>Confidential</option>
                    <option>Internal</option>
                    <option>Restricted</option>
                    <option>Public</option>
                </select></label
            >
            <label
                >Brand color<input type="color" name="color" v-model="color"
            /></label>
            <label class="sm:col-span-2"
                >Logo for dark background (optional)<input
                    ref="fileInput"
                    type="file"
                    name="logo"
                    accept="image/png,image/jpeg"
                    @change="showLogo"
            /></label>
            <button
                v-if="preview"
                type="button"
                class="underline"
                @click="removeLogo"
            >
                Remove logo
            </button>
        </fieldset>
        <p class="text-xs">
            PNG or JPEG up to 512 KB and 2,000 × 2,000 pixels. Saving keeps the
            name, reference, classification, color and logo in this browser
            until deleted. Studio sends the selected profile with PDF exports.
            Classification labels do not restrict access.
        </p>
        <p v-if="error" role="alert" class="mt-2 text-red-800">{{ error }}</p>
        <div class="mt-3 flex flex-wrap gap-3">
            <button
                type="submit"
                class="cursor-pointer rounded-lg bg-teal-800 px-3 py-2 font-semibold text-white"
                :disabled="busy || exporting"
            >
                Save and use profile
            </button>
            <button
                v-if="from"
                value="once"
                class="cursor-pointer underline"
                :disabled="busy || exporting"
            >
                Download branded PDF
            </button>
        </div>
    </form>
</template>
<style scoped>
input,
select {
    display: block;
    width: 100%;
    margin-top: 4px;
    background: white;
    padding: 8px;
    border: 1px solid #91aba4;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 400;
}
input[type='color'] {
    height: 39px;
    padding: 3px;
    cursor: pointer;
}
</style>
