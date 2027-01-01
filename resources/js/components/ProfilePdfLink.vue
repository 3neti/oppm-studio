<script setup lang="ts">
import {
    activeProfile,
    exporting,
    exportProfile,
} from '@/composables/organizationProfiles';
defineProps<{ href?: string; preview?: boolean }>();
</script>
<template>
    <component
        :is="activeProfile ? 'button' : 'a'"
        :href="activeProfile ? undefined : href"
        :disabled="activeProfile && (!href || exporting)"
        :type="activeProfile ? 'button' : undefined"
        @click="
            activeProfile && href && exportProfile(href, activeProfile, preview)
        "
        ><slot
    /></component>
</template>
