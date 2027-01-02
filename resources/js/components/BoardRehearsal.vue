<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { rehearsalSchedule } from '@/composables/rehearsal';

const props = defineProps<{
    steps: { label: string; time: string }[];
    step: number;
}>();
const emit = defineEmits<{ navigate: [number] }>();
const schedule = computed(() => rehearsalSchedule(props.steps));
const elapsed = ref(0);
const active = ref(false);
const running = ref(false);
const clock = computed(() => schedule.value.at(elapsed.value));
let origin = 0;
let timer: number | undefined;

function pause() {
    window.clearInterval(timer);
    running.value = false;
}
function tick() {
    elapsed.value = Math.min(
        schedule.value.duration,
        (performance.now() - origin) / 1000,
    );

    if (props.step !== clock.value.index) {
emit('navigate', clock.value.index);
}

    if (!clock.value.remaining) {
pause();
}
}
function play() {
    if (running.value) {
        tick();
        pause();

        return;
    }

    if (!active.value || !clock.value.remaining) {
        active.value = true;
        elapsed.value = 0;
        emit('navigate', 0);
    }

    origin = performance.now() - elapsed.value * 1000;
    running.value = true;
    timer = window.setInterval(tick, 200);
}
function reset() {
    pause();
    active.value = false;
    elapsed.value = 0;
    emit('navigate', 0);
}
watch(
    () => props.step,
    (index) => {
        if (active.value && index !== clock.value.index) {
            elapsed.value = schedule.value.start(index);
            origin = performance.now() - elapsed.value * 1000;
        }
    },
);
onBeforeUnmount(pause);
const countdown = computed(() => {
    const seconds = Math.ceil(clock.value.remaining);

    return (
        Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')
    );
});
</script>
<template>
    <section
        aria-label="Private rehearsal"
        class="mb-3 rounded-lg bg-teal-950 p-3 text-xs text-white"
    >
        <div class="flex items-center justify-between">
            <strong>Private rehearsal</strong
            ><span class="text-xl font-bold text-teal-200 tabular-nums">{{
                countdown
            }}</span>
        </div>
        <progress
            class="my-1 block h-1.5 w-full accent-teal-300"
            aria-label="Rehearsal elapsed seconds"
            :value="Math.floor(elapsed)"
            :max="schedule.duration"
        />
        <p v-if="!active">
            Auto-advance through seven steps. Jumping to a step moves the clock.
        </p>
        <p v-else-if="!clock.remaining" role="status">
            Time’s up. Confirm the decision, owner and due date.
        </p>
        <p v-else>
            {{ running ? '' : 'Paused · ' }}{{ clock.stepSeconds }}s ·
            {{ steps[step].label }} → {{ steps[step + 1]?.label ?? 'Close' }}
        </p>
        <div class="mt-2 flex gap-2 font-semibold">
            <button
                class="min-h-9 flex-1 cursor-pointer rounded-md bg-teal-100 text-teal-950"
                @click="play"
            >
                {{
                    running
                        ? 'Pause'
                        : !active
                          ? 'Start rehearsal'
                          : clock.remaining
                            ? 'Resume'
                            : 'Rehearse again'
                }}
            </button>
            <button
                v-if="active"
                class="cursor-pointer rounded-md border px-3"
                @click="reset"
            >
                Reset
            </button>
        </div>
    </section>
</template>
