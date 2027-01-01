<script setup lang="ts">
import { ref } from 'vue';
import BookBranding from '@/components/BookBranding.vue';
import {
    activeProfile,
    profiles,
    profileError,
    selectProfile,
    saveProfile,
    downloadBlob,
} from '@/composables/organizationProfiles';
const editing = ref(false);
const create = ref(false);
function exportCurrent() {
    downloadBlob(
        new Blob([JSON.stringify(activeProfile.value)], {
            type: 'application/json',
        }),
        'organization-profile.json',
    );
}
function remove() {
    const item = activeProfile.value;

    if (
        item &&
        window.confirm('Delete ' + item.organization + ' from this browser?')
    ) {
        selectProfile(
            '',
            profiles.value.filter((p) => p.organization !== item.organization),
        );
        editing.value = false;
    }
}
async function importFile(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    try {
        if (file.size > 710000) {
            throw new Error();
        }

        const data = JSON.parse(await file.text());

        if (
            profiles.value.some(
                (p) => p.organization === data.organization?.trim(),
            ) &&
            !window.confirm('Replace this saved organization profile?')
        ) {
            return;
        }

        if (await saveProfile(data)) {
            editing.value = false;
        }
    } catch {
        profileError.value = 'Choose a valid OPPM Studio organization profile.';
    } finally {
        input.value = '';
    }
}
</script>
<template>
    <section
        class="my-3 rounded-lg border border-teal-900/15 bg-white p-3 text-xs text-teal-950"
        aria-label="Organization branding"
    >
        <div class="flex flex-wrap items-center gap-3">
            <label
                class="flex min-w-0 flex-1 flex-wrap items-center gap-2 font-semibold"
                >Organization profile
                <select
                    class="min-w-32 flex-1 rounded border border-slate-300 p-1.5"
                    :value="activeProfile?.organization ?? ''"
                    @change="
                        selectProfile(
                            ($event.target as HTMLSelectElement).value,
                        );
                        editing = false;
                    "
                >
                    <option value="">No saved branding</option>
                    <option v-for="item in profiles" :key="item.organization">
                        {{ item.organization }}
                    </option>
                </select></label
            >
            <button
                type="button"
                class="cursor-pointer font-semibold underline"
                @click="
                    editing = !editing;
                    create = false;
                "
            >
                {{ editing ? 'Close profiles' : 'Manage profiles' }}
            </button>
        </div>
        <p v-if="activeProfile" class="mt-2">
            {{ activeProfile.classification }} ·
            {{ activeProfile.reference || 'Automatic document references' }} ·
            This browser remembers each revision selection. Downloads do not
            advance it or save a PDF history.
        </p>
        <div v-if="editing" class="mt-3">
            <div class="mb-3 flex flex-wrap items-center gap-3">
                <button type="button" class="underline" @click="create = true">
                    New profile
                </button>
                <template v-if="activeProfile">
                    <button
                        type="button"
                        class="underline"
                        @click="create = false"
                    >
                        Edit selected
                    </button>
                    <button
                        type="button"
                        class="underline"
                        @click="exportCurrent()"
                    >
                        Export profile
                    </button>
                    <button
                        type="button"
                        class="text-red-800 underline"
                        @click="remove"
                    >
                        Delete profile
                    </button>
                </template>
                <label class="cursor-pointer underline"
                    >Import profile<input
                        class="block max-w-56"
                        type="file"
                        accept=".json"
                        @change="importFile"
                /></label>
            </div>
            <BookBranding
                :key="create ? 'new' : activeProfile?.organization"
                :initial="create ? undefined : activeProfile"
                @saved="editing = false"
            />
        </div>
        <p v-if="profileError" role="alert" class="mt-2 text-red-800">
            {{ profileError }}
        </p>
    </section>
</template>
