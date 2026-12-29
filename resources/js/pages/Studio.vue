<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    FileText,
    Focus,
    Maximize,
    Minus,
    Plus,
    ArrowUpRight,
    Eye,
} from '@lucide/vue';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';

type Primitive = {
    tag: 'line' | 'rect' | 'text' | 'circle';
    attrs: Record<string, string | number>;
    text?: string;
};

const props = defineProps<{
    paper: [number, number, number, number];
    project: string;
    elements: Primitive[];
    tasks: number;
    days: number;
    objectives: number;
    pdfUrl: string;
}>();

const modes = [
    { name: 'Paper', icon: FileText },
    { name: 'Focus', icon: Focus },
] as const;
const focus = ref(false);
const viewport = ref<HTMLElement>();
const available = ref({ width: 0, height: 0 });
const zoom = ref(1);

const grid = [31, 41, 690, 533];
const box = computed(() => (focus.value ? grid : props.paper));
const width = computed(() => {
    const { width: w, height: h } = available.value;
    const margin = w < 640 ? 20 : 48;
    const fit = focus.value
        ? w
        : Math.min(
              w - margin,
              ((h - margin) * props.paper[2]) / props.paper[3],
          );

    return Math.max(1, fit * zoom.value);
});
let observer: ResizeObserver | undefined;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        available.value = entry.contentRect;
    });
    observer.observe(viewport.value!);
});
onUnmounted(() => observer?.disconnect());

function fit(useFocus = focus.value) {
    focus.value = useFocus;
    zoom.value = 1;
    viewport.value?.scrollTo(0, 0);
}
async function scale(step: number) {
    const el = viewport.value!;
    const x = (el.scrollLeft + el.clientWidth / 2) / el.scrollWidth;
    const y = (el.scrollTop + el.clientHeight / 2) / el.scrollHeight;
    zoom.value = Math.min(5, Math.max(0.5, zoom.value + step));
    await nextTick();
    el.scrollTo(
        el.scrollWidth * x - el.clientWidth / 2,
        el.scrollHeight * y - el.clientHeight / 2,
    );
}
const drag = ref<{ x: number; y: number }>();
function startPan(event: PointerEvent) {
    if (event.button !== 0 || event.pointerType === 'touch') {
        return;
    }

    const el = viewport.value!;
    el.setPointerCapture(event.pointerId);
    drag.value = {
        x: event.clientX + el.scrollLeft,
        y: event.clientY + el.scrollTop,
    };
}
function pan(event: PointerEvent) {
    if (drag.value) {
        viewport.value?.scrollTo(
            drag.value.x - event.clientX,
            drag.value.y - event.clientY,
        );
    }
}
</script>
<template>
    <main class="flex h-dvh flex-col bg-white text-[13px] text-slate-800">
        <Head title="Task 7 · OPPM Studio" />
        <header
            class="flex min-h-15 items-center gap-4 border-b border-slate-200 px-4 sm:px-6"
        >
            <div
                class="flex items-center gap-2.5 text-base font-semibold tracking-tight"
            >
                <svg
                    width="30"
                    height="30"
                    viewBox="0 0 30 30"
                    aria-hidden="true"
                >
                    <rect width="30" height="30" rx="8" fill="#096758" />
                    <path
                        d="M7 8h16v14H7z M7 13h16 M13 13v9 M13 13l10 9 M13 22l10-9"
                        stroke="white"
                        stroke-width="1.45"
                        fill="none"
                    />
                </svg>
                OPPM Studio
            </div>
            <div
                class="hidden border-l border-slate-200 pl-4 font-medium text-slate-600 md:block"
            >
                {{ project }}
            </div>
            <a
                :href="pdfUrl"
                target="_blank"
                rel="noopener"
                class="ml-auto flex items-center gap-2 rounded-lg bg-[#096758] px-3.5 py-2 font-semibold text-white hover:bg-teal-900"
                >View PDF <ArrowUpRight :size="15"
            /></a>
        </header>
        <nav
            aria-label="Document view"
            class="flex items-center justify-between border-b border-slate-200 px-2 py-2 sm:px-6"
        >
            <div class="flex rounded-lg bg-slate-100 p-0.5">
                <button
                    v-for="mode in modes"
                    :key="mode.name"
                    :aria-pressed="focus === (mode.name === 'Focus')"
                    @click="fit(mode.name === 'Focus')"
                >
                    <component :is="mode.icon" :size="15" />{{ mode.name }}
                </button>
            </div>
            <div class="flex items-center gap-0.5">
                <button
                    aria-label="Zoom out"
                    :disabled="zoom <= 0.5"
                    @click="scale(-0.25)"
                >
                    <Minus :size="16" />
                </button>
                <button
                    title="Reset zoom"
                    class="min-w-14 tabular-nums"
                    @click="fit()"
                >
                    {{ Math.round(zoom * 100) }}%
                </button>
                <button
                    aria-label="Zoom in"
                    :disabled="zoom >= 5"
                    @click="scale(0.25)"
                >
                    <Plus :size="16" />
                </button>
                <span
                    class="mx-2 hidden h-5 border-l border-slate-200 sm:block"
                />
                <button aria-label="Fit view" title="Fit view" @click="fit()">
                    <Maximize :size="15" /><span class="hidden sm:inline"
                        >Fit</span
                    >
                </button>
            </div>
        </nav>
        <section
            ref="viewport"
            tabindex="0"
            aria-label="Work plan. Drag to pan or use arrow keys."
            class="workspace flex min-h-0 flex-1 touch-auto overflow-auto select-none focus-visible:outline-teal-700"
            :class="drag ? 'cursor-grabbing' : 'cursor-grab'"
            @pointerdown="startPan"
            @pointermove="pan"
            @lostpointercapture="drag = undefined"
            @keydown.esc="fit(false)"
            @keydown.+.prevent="scale(0.25)"
            @keydown.-.prevent="scale(-0.25)"
            @keydown.0="fit()"
        >
            <svg
                role="img"
                :aria-label="project"
                :viewBox="box.join(' ')"
                :width="width"
                :height="(width * box[3]) / box[2]"
                class="m-auto shrink-0 bg-white text-left"
                :class="{ paper: !focus }"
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
            </svg>
        </section>
        <footer
            class="flex items-center gap-3 border-t border-slate-200 px-4 py-2 text-xs text-slate-600 sm:px-6"
        >
            <span class="flex items-center gap-1.5 font-medium text-teal-800"
                ><Eye :size="14" /> Read only</span
            >
            <span>{{ tasks }} tasks</span
            ><span>{{ objectives }} objectives</span
            ><span>{{ days }} days</span>
            <span class="ml-auto hidden sm:inline"
                >A4 landscape &nbsp; · &nbsp; 1 page</span
            >
        </footer>
    </main>
</template>
<style scoped>
.workspace {
    background-color: #edf1f3;
    background-image: radial-gradient(#cfd7da 0.7px, transparent 0.85px);
    background-size: 16px 16px;
}
.paper {
    box-shadow:
        0 0 0 1px #182b3912,
        0 2px 4px #182b390d,
        0 10px 26px #182b3912;
}
button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 32px;
    padding: 0 9px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 500;
    color: #475569;
}
button:hover {
    background: #e8eef0;
}
button:disabled {
    opacity: 0.4;
    cursor: default;
}
button[aria-pressed='true'] {
    background: white;
    color: #096758;
    box-shadow: 0 1px 3px #1b374524;
    font-weight: 600;
}
@media (max-width: 400px) {
    button {
        padding: 0 6px;
    }
}
</style>
