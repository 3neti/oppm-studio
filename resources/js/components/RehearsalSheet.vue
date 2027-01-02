<script setup lang="ts">
import ExecutionEvidence from '@/components/ExecutionEvidence.vue';
export type Mark = {
    tag: 'line' | 'rect' | 'text' | 'circle';
    attrs: Record<string, string | number>;
    text?: string;
};
defineProps<{
    paper: number[];
    box: number[];
    elements: Mark[];
    highlights: number[][];
}>();
</script>
<template>
    <svg
        :viewBox="box.join(' ')"
        role="img"
        aria-label="The First 100 Orders · Day 14"
        style="
            display: block;
            width: 100%;
            height: 100%;
            white-space: pre;
            font-kerning: none;
            text-rendering: geometricPrecision;
        "
    >
        <rect
            :x="box[0]"
            :y="box[1]"
            :width="box[2]"
            :height="box[3]"
            fill="white"
        />
        <component
            v-for="(item, index) in elements"
            :key="index"
            :is="item.tag"
            v-bind="item.attrs"
        >
            {{ item.text }}
        </component>
        <ExecutionEvidence :paper="paper" :highlights="highlights" />
    </svg>
</template>
