<script setup lang="ts">
import { useEventListener } from '@vueuse/core';
import { ref, watch } from 'vue';
import ExampleSheet from '@/components/ExampleSheet.vue';

const props = defineProps<{
    title: string;
    elements: InstanceType<typeof ExampleSheet>['$props']['elements'];
}>();
const emit = defineEmits<{ enlarge: [x: number, y: number] }>();
const sheet = ref<HTMLButtonElement>();
const lens = ref<{
    left: number;
    top: number;
    width: number;
    x: number;
    y: number;
    size: number;
}>();
function hide() {
    lens.value = undefined;
}
watch(() => props.title, hide);
useEventListener('scroll', hide);
useEventListener('resize', hide);
useEventListener('blur', hide);
function magnify(event: PointerEvent) {
    if (event.pointerType !== 'mouse' || event.buttons) {
        return;
    }

    const rect = sheet.value!.getBoundingClientRect();
    const size = Math.min(
        310,
        window.innerWidth * 0.65,
        window.innerHeight * 0.65,
    );
    const left = Math.max(
        4,
        Math.min(event.clientX - size / 2, window.innerWidth - size - 4),
    );
    const top = Math.max(
        4,
        Math.min(event.clientY - size / 2, window.innerHeight - size - 4),
    );
    const scale = Math.max(2.6, 1880 / rect.width);
    lens.value = {
        size,
        left,
        top,
        width: rect.width * scale,
        x: event.clientX - left - (event.clientX - rect.left) * scale,
        y: event.clientY - top - (event.clientY - rect.top) * scale,
    };
}
function enlarge(event: MouseEvent) {
    hide();
    const box = sheet.value!.getBoundingClientRect();

    if (event.detail === 0) {
        emit('enlarge', 0, 0);

        return;
    }

    emit(
        'enlarge',
        (event.clientX - box.left) / box.width,
        (event.clientY - box.top) / box.height,
    );
}
</script>
<template>
    <div class="paper">
        <div class="relative">
            <ExampleSheet :title="title" :elements="elements" />
            <button
                ref="sheet"
                class="absolute inset-0 h-full w-full focus-visible:outline-2 focus-visible:outline-teal-800"
                :class="lens ? 'cursor-none' : 'cursor-zoom-in'"
                :aria-label="'View full plan for ' + title"
                @pointermove="magnify"
                @pointerenter="magnify"
                @pointerleave="hide"
                @pointercancel="hide"
                @keydown.esc="hide"
                @click="enlarge"
            />
        </div>
        <div
            v-if="lens"
            aria-hidden="true"
            class="lens"
            :style="{
                width: lens.size + 'px',
                height: lens.size + 'px',
                transform:
                    'translate3d(' + lens.left + 'px,' + lens.top + 'px,0)',
            }"
        >
            <div
                :style="{
                    width: lens.width + 'px',
                    transform:
                        'translate3d(' + lens.x + 'px,' + lens.y + 'px,0)',
                }"
            >
                <ExampleSheet :title="title" :elements="elements" />
            </div>
        </div>
    </div>
</template>
<style scoped>
.paper {
    padding: 1.6%;
    background: white;
    box-shadow: 0 3px 12px #0d3b3026;
}
.lens {
    position: fixed;
    top: 0;
    left: 0;
    z-index: 20;
    overflow: hidden;
    pointer-events: none;
    border-radius: 50%;
    background: white;
    box-shadow:
        0 0 0 3px #096758,
        0 0 0 6px white,
        0 12px 35px #082d2966;
}
</style>
