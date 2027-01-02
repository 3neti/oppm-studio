<script setup lang="ts">
import type { RecoveryMark } from '@/composables/recoverySheet';
defineProps<{ marks: RecoveryMark[] }>();
</script>
<template>
    <g
        v-if="marks.length"
        aria-label="Engineering recovery"
        pointer-events="none"
    >
        <template v-for="(mark, i) in marks" :key="i">
            <text
                v-if="mark.text"
                :x="mark.x"
                :y="mark.y"
                :font-size="mark.size"
                font-family="Arimo, Arial, sans-serif"
                font-weight="700"
                :fill="mark.fill"
            >
                {{ mark.text }}
            </text>
            <rect
                v-else
                :x="mark.x"
                :y="mark.y"
                :width="mark.w"
                :height="mark.h"
                :fill="mark.fill"
            />
        </template>
    </g>
</template>
