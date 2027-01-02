<script setup lang="ts">
import { defineAsyncComponent, computed, onBeforeUnmount, ref } from 'vue';
import { dayZeroSheet } from '@/composables/dayZero';

const props = defineProps<{
    elements: Parameters<typeof dayZeroSheet>[0];
    offline?: boolean;
    hasWork?: boolean;
}>();
defineEmits<{ start: [] }>();
const DayZeroBuilder = defineAsyncComponent(
    () => import('@/components/DayZeroBuilder.vue'),
);
const building = ref(false),
    ownStep = ref(0);
function toggleBuild() {
    pause();

    if (!building.value) {
        ownStep.value = Math.max(1, step.value);
    }

    building.value = !building.value;
}
const whole = [31, 41, 690, 531];
const scenes = [
    {
        title: 'A blank page',
        copy: 'Start with one question. What must this project achieve?',
        box: whole,
        seconds: 5,
    },
    {
        title: 'Set the WIG',
        copy: 'The wildly important goal (WIG) is to grow from 0 to 100 paid orders by Day 30, within $5,000.',
        box: [94, 64, 438, 17],
        seconds: 10,
    },
    {
        title: 'Choose the score',
        copy: 'Paid orders tell Ana whether she’s winning. Two early signals are eight launch tasks and same-day replies to 45 of every 50 inquiries.',
        box: [350, 455, 366, 64],
        seconds: 11,
    },
    {
        title: 'Name the objectives',
        copy: 'Launch the store, reply the same day, secure checkout and win orders. Each objective gets its own column.',
        box: [35, 381, 60, 186],
        seconds: 9,
    },
    {
        title: 'Break it into tasks',
        copy: 'Start with prices and stock. An open circle connects each task to the objectives it supports.',
        box: [35, 85, 261, 227],
        seconds: 10,
    },
    {
        title: 'Draw the schedule',
        copy: 'Each outlined square reserves a day of work. Open the store on Day 7 and review orders on Days 14 and 21.',
        box: [296, 85, 326, 370],
        seconds: 10,
    },
    {
        title: 'Assign responsibility',
        copy: 'R does the work. A answers for the result. C gives advice and I gets updates. Ana can hold both A and R.',
        box: [619, 84, 98, 373],
        seconds: 10,
    },
    {
        title: 'Prepare for risks',
        copy: 'What if inquiries go unanswered? Ben checks replies on Day 14. Solid circles show direct impact and open circles show indirect impact.',
        box: [35, 311, 682, 43],
        seconds: 10,
    },
    {
        title: 'Write the forecast',
        copy: 'Ana will check for 40 paid orders on Day 14. Writing down the checkpoint now gives the team a reason to act early.',
        box: [93, 526, 623, 42],
        seconds: 9,
    },
    {
        title: 'Ready for Day 1',
        copy: 'The Day 0 plan is complete. All 16 tasks are still open. Print the sheet or open the demo to record the first day’s work.',
        box: whole,
        seconds: 0,
    },
];
const visible = ref(false);
const modal = ref<HTMLDialogElement>();
const animating = ref(false);
const step = ref(0),
    focus = ref(false),
    playing = ref(false),
    reduced = ref(false);
const last = scenes.length - 1;
const scene = computed(() => scenes[step.value]);
const marks = computed(() => {
    const items = dayZeroSheet(props.elements);
    const counts = scenes.map(() => 0),
        seen = scenes.map(() => 0);

    for (const item of items) {
        counts[item.step]++;
    }

    return items.map((item) => {
        const i = item.step;
        const delay =
            i === 1
                ? item.attrs.y === 75
                    ? 0
                    : 1.25
                : (Math.min(4, counts[i] * 0.32) * seen[i]++) / counts[i];

        return { ...item, delay: delay + 's' };
    });
});
const camera = computed(() => {
    const [x, y, w, h] = scene.value.box;
    const k = focus.value ? Math.min(3.4, 662 / w, 505 / h) : 1;
    const cx = Math.min(721 - 345 / k, Math.max(31 + 345 / k, x + w / 2));
    const cy = Math.min(572 - 265.5 / k, Math.max(41 + 265.5 / k, y + h / 2));

    return (
        'translate(' +
        (376 - k * cx) +
        'px,' +
        (306.5 - k * cy) +
        'px) scale(' +
        k +
        ')'
    );
});
let timer: number,
    deadline = 0,
    remaining = 0;
function pause() {
    if (playing.value) {
        remaining = Math.max(0, deadline - performance.now());
    }

    playing.value = false;
    clearTimeout(timer);
}
function play() {
    if (step.value === last) {
        go(0, true);

        return;
    }

    playing.value = true;
    deadline = performance.now() + remaining;
    timer = window.setTimeout(() => go(step.value + 1, true), remaining);
}
function go(n: number, auto = false) {
    pause();
    animating.value = auto;
    step.value = Math.max(0, Math.min(last, n));
    remaining = scene.value.seconds * 1000;

    if (auto && step.value !== last) {
        play();
    }
}
function open() {
    reduced.value = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    focus.value = false;
    visible.value = true;
    modal.value?.showModal();

    if (!building.value) {
        go(0, !reduced.value);
    }
}
onBeforeUnmount(pause);
const initialGoal = ref('');
const generation = ref(0);
function begin(goal: string) {
    if (!goal || props.offline) {
        return;
    }

    if (!ownStep.value || goal !== initialGoal.value) {
        if (
            ownStep.value &&
            !window.confirm(
                'Start a new guided plan? This replaces your unfinished setup.',
            )
        ) {
            return;
        }

        initialGoal.value = goal;
        generation.value++;
        ownStep.value = 1;
    }

    building.value = true;
    open();
    focus.value = window.matchMedia('(max-width: 820px)').matches;

    if (modal.value) {
        modal.value.scrollTop = 0;
    }
}
defineExpose({ open, begin });
</script>
<template>
    <Teleport to="body"
        ><dialog
            ref="modal"
            class="tour"
            aria-label="Day 0 walkthrough"
            @close="
                pause();
                visible = false;
            "
            @keydown.left="!building && go(step - 1)"
            @keydown.right="!building && go(step + 1)"
        >
            <header class="flex flex-wrap items-center justify-between gap-2">
                <strong
                    >{{ building ? 'My project' : 'The First 100 Orders' }}
                    <span class="font-normal text-teal-200">
                        / Day 0</span
                    ></strong
                >
                <div class="flex flex-wrap gap-1">
                    <button
                        v-if="!offline"
                        class="bg-amber-100 text-teal-950"
                        @click="toggleBuild"
                    >
                        {{ building ? 'Back to example' : 'Build my own' }}
                    </button>
                    <button :aria-pressed="!focus" @click="focus = false">
                        Paper
                    </button>
                    <button :aria-pressed="focus" @click="focus = true">
                        Focus
                    </button>
                    <button
                        aria-label="Close walkthrough"
                        @click="modal?.close()"
                    >
                        ✕
                    </button>
                </div>
            </header>
            <DayZeroBuilder
                v-if="ownStep"
                :key="generation"
                :initial-goal="initialGoal"
                v-show="building"
                v-model="ownStep"
                :focus="focus"
                :has-work="!!hasWork"
            />
            <main v-if="!building">
                <div class="stage">
                    <svg
                        v-if="visible"
                        viewBox="31 41 690 531"
                        role="img"
                        :aria-label="'The First 100 Orders · ' + scene.title"
                        :class="{ paused: !playing }"
                    >
                        <g class="camera" :style="{ transform: camera }">
                            <component
                                v-for="(item, i) in marks"
                                :key="i"
                                :is="item.tag"
                                v-bind="item.attrs"
                                :class="{
                                    writing:
                                        item.step === 1 &&
                                        item.attrs.y === 75 &&
                                        step === 1 &&
                                        animating,
                                    future: item.step > step,
                                    arriving:
                                        item.step === step &&
                                        step > 0 &&
                                        animating,
                                    muted:
                                        step > 0 &&
                                        step < last &&
                                        item.step !== step,
                                }"
                                :style="{ '--delay': item.delay }"
                            >
                                {{ item.text }}
                            </component>
                            <rect
                                v-if="step > 0 && step < last"
                                class="spot"
                                :x="scene.box[0]"
                                :y="scene.box[1]"
                                :width="scene.box[2]"
                                :height="scene.box[3]"
                                fill="none"
                                stroke="#00836b"
                                stroke-width="1.4"
                            />
                        </g>
                    </svg>
                </div>
                <aside
                    class="flex flex-col justify-center gap-4"
                    aria-live="polite"
                >
                    <div
                        class="text-xs font-bold tracking-widest text-teal-700"
                    >
                        DAY 0 &nbsp; / &nbsp; {{ step + 1 }} OF
                        {{ scenes.length }}
                    </div>
                    <h2 class="font-serif text-3xl leading-tight">
                        {{ scene.title }}
                    </h2>
                    <p>{{ scene.copy }}</p>
                    <div v-if="step === last" class="grid gap-2">
                        <button
                            v-if="!offline"
                            class="primary"
                            @click="
                                modal?.close();
                                $emit('start');
                            "
                        >
                            Open Day 1 demo →
                        </button>
                        <button
                            @click="modal?.ownerDocument.defaultView?.print()"
                        >
                            Print Day 0
                        </button>
                    </div>
                </aside>
            </main>
            <footer v-if="!building">
                <nav class="flex gap-1" aria-label="Walkthrough chapters">
                    <button
                        v-for="(s, i) in scenes"
                        :key="s.title"
                        :aria-label="s.title"
                        :title="s.title"
                        :aria-current="i === step ? 'step' : undefined"
                        :class="{ done: i <= step }"
                        @click="go(i)"
                    ></button>
                </nav>
                <div class="flex flex-wrap justify-between gap-1">
                    <button :disabled="!step" @click="go(step - 1)">
                        Back
                    </button>
                    <button class="primary" @click="playing ? pause() : play()">
                        {{
                            step === last
                                ? 'Replay'
                                : playing
                                  ? 'Pause'
                                  : 'Play'
                        }}
                    </button>
                    <button v-if="step !== last" @click="go(last)">
                        Skip to Day 0
                    </button>
                    <button :disabled="step === last" @click="go(step + 1)">
                        Next
                    </button>
                </div>
            </footer>
        </dialog></Teleport
    >
</template>
<style scoped>
.tour {
    margin: auto;
    width: min(96vw, 1440px);
    max-width: 96vw;
    max-height: 96dvh;
    background: #f7faf7;
    color: #103e36;
    border-radius: 18px;
    font:
        16px/1.5 'Open Sans',
        sans-serif;
}
.tour::backdrop {
    background: #062922cf;
}
header {
    padding: 12px 20px;
    background: #103e36;
    color: white;
}
button {
    cursor: pointer;
    border-radius: 8px;
    padding: 8px 14px;
    font-size: 14px;
    font-weight: 600;
}
button:hover,
button[aria-pressed='true'] {
    background: #d4f3e7;
    color: #103e36;
}
button:disabled {
    opacity: 0.45;
    cursor: default;
}
main {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 290px;
}
.stage {
    background: #dae6df;
    display: grid;
    place-items: center;
    padding: 16px;
}
svg {
    width: min(100%, calc((96dvh - 214px) * 1.299));
    background: white;
    box-shadow: 0 4px 18px #0c372c20;
    white-space: pre;
    font-kerning: none;
    text-rendering: geometricPrecision;
}
.camera {
    transition: transform 0.85s ease-in-out;
}
.muted {
    opacity: 0.37;
}
.future {
    opacity: 0;
}
.paused .arriving,
.paused .writing.arriving {
    animation-play-state: paused;
}
.arriving {
    animation: reveal 0.5s ease-out var(--delay) backwards;
}
.arriving.writing {
    animation: write-goal 1.2s ease-out backwards;
}
@keyframes write-goal {
    from {
        clip-path: inset(0 100% 0 0);
    }
    to {
        clip-path: inset(0 0 0 0);
    }
}
@keyframes reveal {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
aside {
    padding: 24px;
}
footer {
    padding: 4px 18px 12px;
}
nav button {
    flex: 1;
    min-width: 0;
    padding: 12px 0;
}
nav button:after {
    display: block;
    content: '';
    height: 5px;
    border-radius: 4px;
    background: #bfcec8;
}
nav .done:after {
    background: #00735e;
}
nav [aria-current]:after {
    background: #b46013;
}
.primary {
    background: #006750;
    color: white;
}
@media (max-width: 800px) {
    main {
        display: block;
    }
    aside {
        padding: 14px;
        gap: 6px;
        font-size: 14px;
    }
    aside h2 {
        font-size: 22px;
    }
    button {
        font-size: 12px;
        padding: 8px;
    }
    footer,
    header {
        padding: 8px;
    }
    svg {
        width: 100%;
    }
    .stage {
        padding: 7px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .camera {
        transition: none;
    }
    .arriving,
    .arriving.writing {
        animation: none;
    }
}
@media print {
    @page day-zero {
        size: A4 landscape;
        margin: 10mm;
    }
    :global(body:has(.tour[open]) > #app) {
        display: none;
    }
    :global(body:has(.tour[open])) {
        page: day-zero;
    }
    .tour[open] {
        page: day-zero;
        border-radius: 0;
        position: static;
        max-height: none;
        width: 100%;
        max-width: none;
    }
    .tour::backdrop,
    aside,
    footer,
    header,
    .spot {
        display: none;
    }
    main,
    .stage {
        background: white;
        display: block;
        padding: 0;
    }
    svg {
        width: 240mm;
        margin: auto;
        box-shadow: none;
    }
    .camera {
        transform: none !important;
        transition: none;
    }
}
</style>
