<script setup lang="ts">
defineProps<{ paper: number[]; highlights: number[][] }>();
</script>
<template>
    <g v-if="highlights.length" pointer-events="none" aria-hidden="true">
        <mask
            id="execution-dim"
            maskUnits="userSpaceOnUse"
            x="0"
            y="0"
            :width="paper[2]"
            :height="paper[3]"
        >
            <rect
                x="0"
                y="0"
                :width="paper[2]"
                :height="paper[3]"
                fill="white"
            />
            <rect
                v-for="([x, y, w, h], i) in highlights"
                :key="i"
                :x="x"
                :y="y"
                :width="w"
                :height="h"
                fill="black"
            />
        </mask>
        <rect
            :width="paper[2]"
            :height="paper[3]"
            fill="#345850"
            opacity=".32"
            mask="url(#execution-dim)"
        />
        <g data-evidence-group>
            <rect
                v-for="([x, y, w, h], i) in highlights"
                :key="i"
                data-evidence
                :x="x - 0.8"
                :y="y - 0.8"
                :width="w + 1.6"
                :height="h + 1.6"
                rx="1.3"
                fill="none"
                stroke="#00715f"
                stroke-width="1.6"
            />
        </g>
    </g>
</template>
