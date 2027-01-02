<script setup lang="ts">
import { computed } from 'vue';
import RevisionHistory from '@/components/RevisionHistory.vue';
import { documentReference } from '@/composables/documentReference';
import {
    downloadBlob,
    profileError,
    activeProfile,
    chooseRevision,
    selectedRevision,
    exporting,
    exportProfile,
} from '@/composables/organizationProfiles';
import type { RecoveryMark } from '@/composables/recoverySheet';
defineOptions({ inheritAttrs: false });
const props = defineProps<{
    href?: string;
    recovery?: RecoveryMark[];
    preview?: boolean;
    project: string;
    reviewDate?: string;
}>();
const generated = computed(() =>
    documentReference(
        activeProfile.value?.organization ?? '',
        props.project,
        new URLSearchParams(props.href?.split('?')[1]),
        props.reviewDate,
    ),
);
const reference = computed(
    () => activeProfile.value?.reference || generated.value,
);
const identity = computed(() =>
    JSON.stringify([reference.value, generated.value]),
);
const revision = computed({
    get: () => selectedRevision(identity.value),
    set: (value: number) => chooseRevision(identity.value, value),
});
async function openPdf() {
    if (!props.href || exporting.value) {
        return;
    }

    const marks = props.recovery;
    const mono =
        new URL(props.href, location.href).searchParams.get('appearance') ===
        'monochrome';
    const finish = marks?.length
        ? async (source: Blob) =>
              (await import('@/lib/recoveryPdf')).addRecovery(
                  source,
                  marks,
                  mono,
              )
        : undefined;

    if (activeProfile.value) {
        await exportProfile(
            props.href,
            { ...activeProfile.value, reference: reference.value },
            props.preview,
            revision.value,
            false,
            undefined,
            undefined,
            undefined,
            finish,
        );

        return;
    }

    if (!finish) {
        return;
    }

    const tab = props.preview ? window.open('about:blank', '_blank') : null;
    exporting.value = true;
    profileError.value = '';

    try {
        if (props.preview && !tab) {
            throw new Error();
        }

        if (tab) {
            tab.opener = null;
        }

        const response = await fetch(props.href);

        if (!response.ok) {
            throw new Error();
        }

        const blob = await finish(await response.blob());

        if (tab) {
            const url = URL.createObjectURL(blob);
            tab.location.replace(url);
            setTimeout(() => URL.revokeObjectURL(url), 60000);
        } else {
            downloadBlob(
                blob,
                (new URL(props.href, location.href).searchParams.get(
                    'filename',
                ) ?? 'OPPM') + '.pdf',
            );
        }
    } catch {
        tab?.close();
        profileError.value =
            'Recovery export failed. Refresh the sheet and retry.';
    } finally {
        exporting.value = false;
    }
}
const custom = computed(
    () => !!activeProfile.value || !!props.recovery?.length,
);
</script>
<template>
    <span
        style="
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        "
    >
        <label v-if="activeProfile && !preview" style="font-size: 12px"
            >Revision
            <select
                v-model.number="revision"
                :aria-label="'Revision for ' + generated"
                :disabled="exporting"
                style="
                    padding: 5px;
                    border: 1px solid #91aba4;
                    border-radius: 6px;
                    background: white;
                    color: #123d35;
                "
            >
                <option v-for="n in 99" :key="n" :value="n">
                    Rev. {{ String(n).padStart(2, '0') }}
                </option>
            </select></label
        >
        <component
            v-bind="$attrs"
            :is="custom ? 'button' : 'a'"
            :href="custom ? undefined : href"
            :aria-description="
                activeProfile
                    ? 'Document reference ' +
                      reference +
                      ', revision ' +
                      revision
                    : undefined
            "
            :disabled="custom && (!href || exporting)"
            :type="custom ? 'button' : undefined"
            @click="custom && openPdf()"
            ><slot /><small
                v-if="activeProfile && !preview"
                aria-hidden="true"
                style="display: block; font-family: monospace"
                >{{ reference }}</small
            ></component
        >
        <RevisionHistory
            :project="project"
            v-if="activeProfile && href && !preview"
            :key="
                JSON.stringify([project, activeProfile.organization, identity])
            "
            :profile="{ ...activeProfile, reference }"
            :series="
                JSON.stringify([project, activeProfile.organization, identity])
            "
            :href="href"
            :revision="revision"
            @choose="revision = $event"
        />
    </span>
</template>
