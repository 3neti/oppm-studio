<script setup lang="ts">
defineProps<{
    title: string;
    elements: {
        tag: string;
        attrs: Record<string, string | number>;
        text?: string;
    }[];
}>();
</script>
<template>
    <svg
        viewBox="31 41 690 531"
        class="block w-full bg-white"
        role="img"
        :aria-label="title + ' one-page project plan'"
        style="
            white-space: pre;
            font-kerning: none;
            text-rendering: geometricPrecision;
        "
    >
        <component
            v-for="(item, index) in elements"
            :key="index"
            :is="item.tag"
            v-bind="item.attrs"
        >
            {{ item.text }}
        </component>
        <slot />
    </svg>
</template>
