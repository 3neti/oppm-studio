<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { raciCoverage } from '@/composables/researchRaci';
const props = defineProps<{
    report: ReturnType<typeof raciCoverage>;
    months: number;
}>();
const firstOver = computed(
    () =>
        props.report.people
            .flatMap((p) => p.effort.filter((e) => e.over).map((e) => e.month))
            .sort((a, b) => a - b)[0],
);
const month = ref(firstOver.value ?? 1);
watch(firstOver, (next) => {
    if (next !== undefined) {
        month.value = next;
    }
});
const people = computed(() =>
    props.report.people.map((person) => {
        const selected = person.effort.find((e) => e.month === month.value);
        const available =
            !person.profile ||
            (month.value >= person.profile.from &&
                month.value <= person.profile.to);
        const budget = available ? person.profile?.monthly_hours : 0;
        const hours = selected?.hours ?? 0;
        const peak = person.effort.reduce(
            (max, e) => Math.max(max, e.hours),
            0,
        );

        return { ...person, selected, available, budget, hours, peak };
    }),
);
const missing = computed(
    () =>
        new Set(
            props.report.people.flatMap((p) =>
                p.effort.flatMap((e) =>
                    e.tasks.filter((t) => !t.total).map((t) => t.index),
                ),
            ),
        ).size,
);
const format = (n: number) => Number(n.toFixed(2));
</script>
<template>
    <section class="space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="font-bold">Monthly person-hours</h3>
            <select
                aria-label="Effort month"
                v-model.number="month"
                class="rounded border border-teal-400 bg-white p-2"
            >
                <option v-for="n in months" :key="n" :value="n">
                    Month {{ n
                    }}{{
                        report.people.some((p) =>
                            p.effort.some((e) => e.over && e.month === n),
                        )
                            ? ' · Over'
                            : ''
                    }}
                </option>
            </select>
        </div>
        <p class="text-xs text-slate-600">
            Each task’s hours are spread evenly across its months and assigned
            to the Responsible person. Peak shows the highest estimated month
            across the plan.
        </p>
        <p
            v-if="missing"
            class="rounded bg-amber-50 p-2 text-xs text-amber-900"
        >
            {{ missing }} of {{ report.tasks.length }} tasks need estimates.
            Totals include only known hours.
        </p>
        <div
            v-for="p in people"
            :key="p.name"
            class="rounded-lg border p-3"
            :class="
                p.selected?.over
                    ? 'border-amber-300 bg-amber-50'
                    : 'border-slate-200'
            "
        >
            <div class="flex flex-wrap justify-between gap-1 font-semibold">
                <span class="wrap-anywhere">{{ p.name }}</span>
                <span
                    >{{
                        p.selected?.missing && !p.hours
                            ? 'Unknown'
                            : format(p.hours) + (p.selected?.missing ? '+' : '')
                    }}
                    / {{ p.budget ?? 'unset' }} h</span
                >
            </div>
            <div class="my-2 h-2 overflow-hidden rounded bg-slate-100">
                <div
                    class="h-full rounded"
                    :class="p.selected?.over ? 'bg-amber-600' : 'bg-teal-700'"
                    :style="{
                        width:
                            (p.budget
                                ? Math.min(100, (100 * p.hours) / p.budget)
                                : p.hours && p.budget === 0
                                  ? 100
                                  : 0) + '%',
                    }"
                ></div>
            </div>
            <div
                class="flex flex-wrap justify-between gap-1 text-xs text-slate-600"
            >
                <span
                    >{{ p.profile?.basis ?? 'Default' }} · Peak
                    {{ format(p.peak) }} h</span
                >
                <strong v-if="p.selected?.over" class="text-amber-900"
                    >{{ format(p.hours - (p.budget ?? 0)) }} h over</strong
                >
                <span v-else-if="!p.available">Unavailable</span>
                <span v-else-if="p.budget === undefined"
                    >Set hours in Manage Team</span
                >
                <span v-else-if="p.selected?.missing">Incomplete estimate</span>
                <span v-else>{{ format(p.budget - p.hours) }} h available</span>
            </div>
            <div
                v-for="task in p.selected?.tasks"
                :key="task.index"
                class="mt-2 border-t border-slate-200 pt-2 text-xs"
            >
                <b
                    >Task {{ task.index + 1 }} ·
                    {{
                        task.hours === undefined
                            ? 'Estimate needed'
                            : format(task.hours) +
                              ' h this month / ' +
                              task.total +
                              ' h total'
                    }}</b
                >
                <p>{{ task.title }}</p>
            </div>
        </div>
    </section>
</template>
