<script setup lang="ts">
import { computed } from 'vue';
import RevisionHistory from '@/components/RevisionHistory.vue';
import { documentReference } from '@/composables/documentReference';
import {
    activeProfile,
    chooseRevision,
    selectedRevision,
    exporting,
    exportProfile,
} from '@/composables/organizationProfiles';
defineOptions({ inheritAttrs: false });
const props = defineProps<{
    href?: string;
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
            :is="activeProfile ? 'button' : 'a'"
            :href="activeProfile ? undefined : href"
            :aria-description="
                activeProfile
                    ? 'Document reference ' +
                      reference +
                      ', revision ' +
                      revision
                    : undefined
            "
            :disabled="activeProfile && (!href || exporting)"
            :type="activeProfile ? 'button' : undefined"
            @click="
                activeProfile &&
                href &&
                exportProfile(
                    href,
                    { ...activeProfile, reference },
                    preview,
                    revision,
                )
            "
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
