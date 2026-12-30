<script setup lang="ts">
import { useMediaQuery } from '@vueuse/core';
defineOptions({ inheritAttrs: false });
defineEmits<{ done: [] }>();
defineProps<{ label?: string }>();
const compact = useMediaQuery('(max-width: 1023px), (pointer: coarse)');
</script>
<template>
    <foreignObject v-bind="$attrs">
        <Teleport to="#setup-editor" :disabled="!compact">
            <div v-if="compact && label" class="rounded-xl bg-white p-4">
                <strong class="mb-3 block">{{ label }}</strong>
                <slot />
                <button
                    type="button"
                    class="mt-3 w-full rounded-lg bg-teal-800 font-semibold text-white"
                    @pointerdown.prevent
                    @click="$emit('done')"
                >
                    Done
                </button>
            </div>
            <slot v-else />
        </Teleport>
    </foreignObject>
</template>
