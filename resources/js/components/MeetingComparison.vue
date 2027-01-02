<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import { meetingReport } from '@/composables/meetingReport';
import type { Metric, Comparison } from '@/composables/meetingReport';
import { pdf } from '@/routes/studio';
const props = defineProps<{
    meetings: WeeklyReview[];
    selected: string;
    revision: string;
}>();
const later = ref(
    props.meetings.findIndex((m) => m.date === props.selected) > 0
        ? props.selected
        : props.meetings.at(-1)!.date,
);
const options = computed(() =>
    props.meetings.filter((m) => m.date < later.value),
);
const earlier = ref(options.value.at(-1)!.date);
const report = ref<Comparison>();
const error = ref(false);
const tab = ref('Board actions');
function movement(row: Metric) {
    if (row.delta === null) {
        return row.current === null ? 'Removed' : 'Added';
    }

    return (
        (row.delta > 0 ? '+' : '') +
        value(row.delta, row.unit === 'percent' ? 'count' : row.unit) +
        (row.unit === 'percent' ? ' pp' : '')
    );
}
function value(n: number | null, unit: string) {
    if (n === null) {
        return '—';
    }

    const amount = n.toLocaleString('en-US', { maximumFractionDigits: 1 });

    return unit === 'count'
        ? amount
        : unit === 'percent'
          ? amount + '%'
          : unit.toUpperCase() + ' ' + amount;
}
watch(
    [earlier, later, () => props.revision],
    async ([start, end, revision], _, cleanup) => {
        report.value = undefined;

        if (start >= end) {
            earlier.value = options.value.at(-1)!.date;

            return;
        }

        const controller = new AbortController();
        cleanup(() => controller.abort());
        error.value = false;

        try {
            const data = await meetingReport(
                start,
                end,
                revision,
                controller.signal,
            );

            if (!controller.signal.aborted) {
                report.value = data;
            }
        } catch {
            if (!controller.signal.aborted) {
                error.value = true;
            }
        }
    },
    { immediate: true },
);
</script>
<template>
    <section aria-label="Historical comparison" class="mt-3">
        <div
            class="grid grid-cols-2 gap-3 rounded-xl bg-teal-900 p-3 text-xs text-white"
        >
            <label
                >Earlier meeting<select
                    v-model="earlier"
                    class="mt-1 block w-full rounded bg-white p-2 text-teal-950"
                >
                    <option v-for="m in options" :key="m.date" :value="m.date">
                        {{ m.date }} · {{ m.snapshotOrigin }}
                    </option>
                </select></label
            >
            <label
                >Later meeting<select
                    v-model="later"
                    class="mt-1 block w-full rounded bg-white p-2 text-teal-950"
                >
                    <option
                        v-for="m in meetings.slice(1)"
                        :key="m.date"
                        :value="m.date"
                    >
                        {{ m.date }} · {{ m.snapshotOrigin }}
                    </option>
                </select></label
            >
        </div>
        <p v-if="error" role="alert">
            Comparison unavailable. Reload the plan and try again.
        </p>
        <p v-else-if="!report" role="status">Comparing saved meetings…</p>
        <template v-else>
            <section
                v-if="report.linked?.some(Boolean)"
                aria-label="Consolidated board packets"
                class="my-3"
            >
                <h3 class="mb-2 font-bold">Consolidated board packets</h3>
                <div class="grid gap-3 md:grid-cols-2">
                    <article
                        v-for="(date, index) in [earlier, later]"
                        :key="date"
                        class="min-w-0 overflow-hidden rounded-lg border border-teal-900/15 bg-white text-xs wrap-anywhere"
                    >
                        <header
                            class="flex flex-wrap justify-between gap-2 bg-teal-950 p-3 font-bold text-white"
                        >
                            {{ date }}
                            <a
                                class="underline"
                                :href="
                                    pdf.url({
                                        query: {
                                            revision,
                                            meeting: date,
                                            historical: 1,
                                            packet: 1,
                                            download: 1,
                                        },
                                    })
                                "
                                :aria-label="'Download packet ' + date"
                                >Download packet</a
                            >
                        </header>
                        <p v-if="!report.linked[index]" class="p-3">
                            No linked project was captured. This packet covers
                            the parent only.
                        </p>
                        <div
                            v-for="([label, text, tone], i) in report.linked[
                                index
                            ] ?? []"
                            :key="i"
                            class="border-b border-teal-900/10 px-3 py-2"
                            :class="
                                tone === 'alert'
                                    ? 'bg-amber-50'
                                    : tone === 'closed'
                                      ? 'bg-emerald-50'
                                      : ''
                            "
                        >
                            <strong class="block text-teal-900">{{
                                label
                            }}</strong>
                            <span class="whitespace-pre-line">{{ text }}</span>
                        </div>
                    </article>
                </div>
            </section>
            <div class="my-3 flex flex-wrap gap-2">
                <button
                    v-for="label in [
                        'Board actions',
                        'OPPM sheet',
                        'Detail changes',
                    ]"
                    :key="label"
                    :aria-pressed="tab === label"
                    class="cursor-pointer rounded-lg border border-teal-800 px-3 py-2 font-semibold aria-pressed:bg-teal-800 aria-pressed:text-white"
                    @click="tab = label"
                >
                    {{ label }}
                </button>
            </div>
            <p class="mb-3 text-xs font-semibold" role="status">
                {{ report.actions.length }} board
                {{ report.actions.length === 1 ? 'action' : 'actions' }} changed
                · {{ report.sheetChanged ? 'OPPM changed' : 'OPPM unchanged' }}
            </p>
            <template v-if="tab === 'Board actions'">
                <p v-if="!report.actions.length">
                    No new decisions or follow-up changes.
                </p>
                <article
                    v-for="(row, i) in report.actions"
                    :key="i"
                    class="mb-2 rounded-xl border border-teal-900/15 bg-white p-3"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 text-xs font-bold"
                    >
                        <span
                            class="rounded px-2 py-1"
                            :class="
                                row.change === 'New decision'
                                    ? 'bg-blue-100 text-blue-900'
                                    : row.change === 'Completed'
                                      ? 'bg-emerald-100 text-emerald-900'
                                      : 'bg-amber-100 text-amber-900'
                            "
                            >{{ row.change }}</span
                        >
                        <span>{{ row.before }} → {{ row.after }}</span>
                    </div>
                    <p class="my-1 font-semibold">{{ row.action }}</p>
                    <p class="text-xs">
                        {{ row.outcome }} · {{ row.decision }}
                    </p>
                    <p class="mt-2 text-xs font-semibold">
                        {{ row.owner }} · Due {{ row.due }}
                    </p>
                </article>
            </template>
            <table v-else class="w-full table-fixed text-left text-xs">
                <thead>
                    <tr>
                        <th class="w-2/5">Measure</th>
                        <th>{{ earlier }}</th>
                        <th>{{ later }}</th>
                    </tr>
                </thead>
                <tbody v-if="tab === 'Detail changes'">
                    <tr v-if="!report.details.length">
                        <td colspan="3">
                            No changes to the tracked project, task or risk
                            details.
                        </td>
                    </tr>
                    <tr
                        v-for="(item, i) in report.details"
                        :key="i"
                        class="bg-amber-100"
                    >
                        <th>{{ item.label }}</th>
                        <td>{{ item.baseline }}</td>
                        <td>{{ item.current }}</td>
                    </tr>
                </tbody>
                <tbody v-else>
                    <template
                        v-for="(rows, title) in report.metrics"
                        :key="title"
                    >
                        <tr>
                            <th colspan="3" class="bg-teal-100">{{ title }}</th>
                        </tr>
                        <tr
                            v-for="(row, i) in rows"
                            :key="i"
                            :class="
                                row.baseline !== row.current
                                    ? 'bg-amber-100 font-bold'
                                    : 'bg-white'
                            "
                        >
                            <th class="font-normal">{{ row.label }}</th>
                            <td>{{ value(row.baseline, row.unit) }}</td>
                            <td>
                                {{ value(row.current, row.unit)
                                }}<span v-if="row.baseline !== row.current">
                                    · {{ movement(row) }}</span
                                >
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </template>
    </section>
</template>
<style scoped>
th,
td {
    padding: 5px 8px;
    border-bottom: 1px solid #dce9e4;
}
</style>
