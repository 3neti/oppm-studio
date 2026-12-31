<script setup lang="ts">
import { ref, watch } from 'vue';
import { exampleSchedule } from '@/routes/studio';
const props = defineProps<{
    example: string;
    start: string;
    end: string;
    weekdays: boolean;
    original: number;
    periodDays: number | 'auto';
}>();
const emit = defineEmits<{ ready: [valid: boolean] }>();
type Span = { start: number; end: number };
const plan = ref<{
    periodDays: number;
    dates: string[];
    ends: string[];
    tasks: (Span & { title: string })[];
    milestones: (Span & { label: string })[];
}>();
const message = ref('');
const retry = ref(0);
const format = (iso: string, year = false) =>
    new Date(iso + 'T00:00:00Z')
        .toLocaleDateString('en-GB', {
            day: 'numeric',
            month: 'short',
            year: year ? 'numeric' : undefined,
            timeZone: 'UTC',
        })
        .replace('Sept', 'Sep');
watch(
    () => [
        props.start,
        props.end,
        props.periodDays,
        props.weekdays,
        props.example,
        retry.value,
    ],
    (_, __, cleanup) => {
        emit('ready', false);
        plan.value = undefined;
        message.value = '';

        if (!props.start || !props.end || props.end < props.start) {
            message.value =
                'Choose both dates with the end on or after the start.';

            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const url = exampleSchedule.url(props.example, {
                    query: {
                        start_date: props.start,
                        end_date: props.end,
                        period_days: props.periodDays,
                        exclude_weekends: props.weekdays ? 1 : 0,
                    },
                });
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                const result = await response.json();

                if (controller.signal.aborted) {
                    return;
                }

                if (!response.ok) {
                    message.value =
                        result.message || 'Unable to load the schedule.';

                    return;
                }

                plan.value = result;
                emit('ready', true);
            } catch {
                if (!controller.signal.aborted) {
                    message.value =
                        'Unable to load the schedule. Check your connection.';
                }
            }
        }, 160);
        cleanup(() => {
            controller.abort();
            clearTimeout(timer);
        });
    },
    { immediate: true },
);
</script>
<template>
    <section class="schedule" aria-label="Schedule preview">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-bold">Schedule preview</h3>
            <span
                v-if="plan"
                class="rounded-full bg-[#d7eee5] px-2.5 py-1 text-xs font-semibold text-[#085947]"
                >{{ original }} days → {{ plan.dates.length }}
                {{
                    plan.periodDays === 31
                        ? 'months'
                        : plan.periodDays === 14
                          ? 'fortnights'
                          : plan.periodDays === 7
                            ? 'weeks'
                            : plan.periodDays === 3
                              ? '× 3 days'
                              : weekdays
                                ? 'weekdays'
                                : 'days'
                }}</span
            >
        </div>
        <p v-if="message" role="alert" class="my-4 text-sm text-red-800">
            {{ message }}
            <button
                v-if="message.startsWith('Unable')"
                type="button"
                class="underline"
                @click="retry++"
            >
                Retry
            </button>
        </p>
        <p v-else-if="!plan" role="status" class="my-4 text-sm">
            Updating schedule…
        </p>
        <template v-else>
            <p role="status" class="mt-2 mb-3 text-sm text-[#395953]">
                {{ format(plan.dates[0], true) }} –
                {{ format(plan.ends[plan.ends.length - 1], true) }}
            </p>
            <div class="rows">
                <div v-for="task in plan.tasks" :key="task.title" class="task">
                    <div class="flex justify-between gap-2">
                        <span>{{ task.title }}</span
                        ><strong class="shrink-0"
                            >{{ format(plan.dates[task.start - 1])
                            }}<template
                                v-if="
                                    plan.dates[task.start - 1] !==
                                    plan.ends[task.end - 1]
                                "
                            >
                                –
                                {{ format(plan.ends[task.end - 1]) }}</template
                            ></strong
                        >
                    </div>
                    <div
                        class="mt-1 h-1.5 overflow-hidden rounded bg-[#dae6e2]"
                    >
                        <div
                            class="h-full rounded bg-[#14836e]"
                            :style="{
                                marginLeft:
                                    ((task.start - 1) * 100) /
                                        plan.dates.length +
                                    '%',
                                width:
                                    ((task.end - task.start + 1) * 100) /
                                        plan.dates.length +
                                    '%',
                            }"
                        ></div>
                    </div>
                </div>
            </div>
            <div
                class="mt-4 flex flex-wrap gap-x-4 gap-y-1 border-t border-[#c7dbd3] pt-3 text-xs"
            >
                <span v-for="band in plan.milestones" :key="band.start"
                    ><strong>{{ band.label }}</strong> ·
                    {{ format(plan.ends[band.start - 1]) }}</span
                >
            </div>
        </template>
    </section>
</template>
<style scoped>
.schedule {
    padding: 20px;
    background: #f0f6f3;
    border-radius: 14px;
    min-width: 0;
}
.rows {
    display: grid;
    gap: 10px;
    font-size: 13px;
    line-height: 1.25;
}
@media (max-width: 759px) {
    .schedule {
        padding: 14px;
    }
    .rows {
        max-height: 225px;
        overflow: auto;
        padding-right: 4px;
        font-size: 12px;
    }
}
</style>
