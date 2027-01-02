<script setup lang="ts">
import { computed, ref } from 'vue';
import { proposalImpact } from '@/composables/proposalImpact';
import type { reviewRows } from '@/composables/proposalReview';
import type { Change, Slot } from '@/composables/scheduleRefinement';
const props = defineProps<{
    rows: ReturnType<typeof reviewRows>;
    slots: Slot[];
    changes: Change[];
    bicycle: boolean;
    months: number;
}>();
const impact = computed(() =>
    proposalImpact(props.rows, props.slots, props.changes, props.bicycle),
);
const capacity = ref<Record<string, number | string>>({});
const format = (value: number) => Number(value.toFixed(2));
</script>
<template>
    <section
        aria-label="Schedule impact"
        class="my-3 space-y-3 rounded-xl border border-slate-300 bg-white p-3 text-slate-800"
    >
        <h4 class="font-bold text-teal-900">
            Schedule impact · {{ impact.compressed.length }} shorter activities
        </h4>
        <div class="space-y-2 rounded-lg bg-amber-50 p-3 text-amber-950">
            <strong>Before committing</strong>
            <p v-for="warning in impact.warnings" :key="warning">
                {{ warning }}
            </p>
            <p v-if="impact.last && impact.last < months">
                No tasks scheduled after M{{ impact.last }} through M{{
                    months
                }}.
            </p>
            <p>
                Check scope, staff availability and funding with each owner.
                Dates alone cannot establish feasibility.
            </p>
        </div>
        <div
            v-for="task in impact.compressed"
            :key="task.id"
            class="flex flex-wrap justify-between gap-x-2 border-b border-slate-100 pb-1"
        >
            <span class="min-w-40 flex-1"
                >{{ task.id }} · {{ task.label }}</span
            >
            <strong class="tabular-nums"
                >{{ task.old }} → {{ task.now }} mo · {{ format(task.rate) }}×
                pace</strong
            >
        </div>
        <div v-if="impact.resources.length">
            <h5 class="font-bold">Peak staffing scenario</h5>
            <p>
                Assume one full-time equivalent (FTE) per original task, shared
                equally among responsible roles. Work stays constant and can run
                in parallel at unchanged productivity. Enter available FTE to
                test for gaps.
            </p>
            <div
                v-for="role in impact.resources"
                :key="role.code"
                class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 p-2"
            >
                <div>
                    <strong
                        >{{ role.name }} · {{ format(role.prior.load) }} →
                        {{ format(role.next.load) }} FTE</strong
                    >
                    <p>
                        {{ role.next.ids }} · M{{ role.next.month
                        }}<template v-if="role.next.end !== role.next.month"
                            >–{{ role.next.end }}</template
                        >
                    </p>
                </div>
                <label
                    >Available
                    <input
                        v-model.number="capacity[role.code]"
                        :aria-label="role.name + ' available FTE'"
                        type="number"
                        min="0"
                        step="any"
                        placeholder="?"
                        class="w-16 rounded border border-slate-400 bg-white p-1"
                /></label>
                <span aria-live="polite" class="font-semibold text-teal-900">{{
                    typeof capacity[role.code] === 'number' &&
                    Number(capacity[role.code]) >= 0
                        ? format(
                              Math.max(
                                  0,
                                  role.next.load - Number(capacity[role.code]),
                              ),
                          ) + ' FTE gap'
                        : 'Unverified'
                }}</span>
            </div>
        </div>
    </section>
</template>
