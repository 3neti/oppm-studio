<script setup lang="ts">
import { watch, onMounted, onBeforeUnmount, ref, computed } from 'vue';
import CorrectiveAction from '@/components/CorrectiveAction.vue';
import type { Escalation } from '@/components/CorrectiveAction.vue';
import type { Recovery } from '@/components/RecoveryPlan.vue';
import { childReport } from '@/routes';
const props = defineProps<{
    title: string;
    open: boolean;
    presenting: boolean;
    revision: string;
    escalations: Escalation[];
    editable: boolean;
}>();
const emit = defineEmits<{
    close: [];
    flags: [number];
    snapshot: [Report | null];
}>();
type Metric = {
    label: string;
    current: number;
    target: number;
    currency: boolean;
    currency_code?: string;
};
export type Report = {
    digest: string;
    revision: string;
    parentStatus: string;
    recoveries: Recovery[];
    childKey: string;
    flags: {
        issue: string;
        code: string;
        kind: 'Mismatch' | 'Escalate';
        title: string;
        action: string;
        owner: string;
    }[];
    project: string;
    leader: string;
    date: string;
    period: number;
    deadline: number;
    savedAt: string | null;
    counts: Record<string, number>;
    total: number;
    metrics: Metric[];
    risks: {
        id: string;
        title: string;
        status: string | null;
        review_day: number | null;
        target_or_threshold: string | null;
    }[];
    forecast: [string, string[]][];
};
const report = ref<Report>();
const outlook = computed(() => {
    const child = report.value;

    if (!child || !child.period) {
        return '';
    }

    const open = child.total - (child.counts.complete ?? 0);
    const left = child.deadline - child.period;

    if (!open) {
        return 'All tasks complete. Check the measures and open risks before closing.';
    }

    return left <= 0
        ? 'At the deadline, ' +
              open +
              ' of ' +
              child.total +
              ' tasks remain open. Confirm a revised completion date.'
        : open + ' tasks remain open with ' + left + ' periods left.';
});
const pastDates = computed(() =>
    report.value?.forecast.some(([, lines]) =>
        Array.from(lines.join(' ').matchAll(/\bDay (\d+)\b/gi)).some(
            (match) => Number(match[1]) < (report.value?.period ?? 0),
        ),
    ),
);
const loading = ref(false);
const error = ref('');
const controller = new AbortController();
const closeButton = ref<HTMLButtonElement>();
const statusNames: Record<string, string> = {
    immediate: 'Immediate',
    pending: 'Pending',
    resolved: 'Resolved',
};
const risks = computed(() =>
    [...(report.value?.risks ?? [])].sort(
        (a, b) => rank(a.status) - rank(b.status),
    ),
);
function rank(status: string | null) {
    return status === 'immediate' ? 0 : status === 'resolved' ? 2 : 1;
}
function amount(metric: Metric, n: number) {
    return (
        (metric.currency
            ? metric.currency_code && metric.currency_code !== 'USD'
                ? metric.currency_code + ' '
                : '$'
            : '') + n.toLocaleString('en-US')
    );
}
async function refresh() {
    if (loading.value) {
        return;
    }

    emit('snapshot', null);
    loading.value = true;
    error.value = '';

    try {
        const response = await fetch(childReport.url(), {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            signal: controller.signal,
        });

        if (!response.ok) {
            throw new Error();
        }

        const data: Report = await response.json();

        if (controller.signal.aborted) {
            return;
        }

        if (data.revision !== props.revision) {
            throw new Error();
        }

        report.value = data;
        emit('snapshot', data);
        emit('flags', data.flags.length);
    } catch {
        error.value =
            'Could not load the latest report. Reopen the parent from My Projects and try again.';
        report.value = undefined;

        if (!controller.signal.aborted) {
            emit('flags', -1);
        }
    } finally {
        loading.value = false;
    }
}
onMounted(() => {
    if (props.open) {
        closeButton.value?.focus({ preventScroll: true });
    }

    void refresh();
});
watch(
    () => props.open,
    (open) => {
        if (open) {
            closeButton.value?.focus({ preventScroll: true });
            void refresh();
        }
    },
    { flush: 'post' },
);
watch(
    () => props.presenting,
    (active) => {
        if (active) {
            void refresh();
        }
    },
);
onBeforeUnmount(() => controller.abort());
</script>
<template>
    <aside
        v-show="open"
        aria-label="Child progress report"
        class="shrink-0 overflow-y-auto border-teal-900/15 bg-[#f5faf7] text-[13px] leading-snug text-teal-950 max-lg:max-h-[50%] max-lg:border-t lg:w-[25rem] lg:border-l print:hidden"
    >
        <header
            class="sticky top-0 z-10 flex items-center justify-between gap-2 bg-teal-950 px-4 py-3 text-white"
        >
            <h2 class="font-bold">{{ title }} · Progress report</h2>
            <button
                class="cursor-pointer rounded border border-white/40 px-2 py-1 text-xs"
                :disabled="loading"
                @click="refresh"
            >
                Refresh
            </button>
            <button
                ref="closeButton"
                aria-label="Close progress report"
                class="cursor-pointer px-1 text-xl"
                @click="$emit('close')"
            >
                ×
            </button>
        </header>
        <p v-if="loading" role="status" class="p-4">Checking the child OPPM…</p>
        <p v-else-if="error" role="alert" class="p-4">{{ error }}</p>
        <div v-else-if="report" class="space-y-4 p-4">
            <div>
                <p class="font-bold">{{ report.project }}</p>
                <p>{{ report.leader }} · {{ report.date }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    {{
                        report.savedAt
                            ? 'Saved ' +
                              new Date(report.savedAt).toLocaleString()
                            : 'Original copy · No saved edits'
                    }}
                    · Read only
                </p>
            </div>
            <section
                aria-label="Consistency and escalation"
                class="rounded-xl border border-teal-900/15 bg-white p-3"
            >
                <h3 class="font-bold">
                    Consistency &amp; escalation · {{ report.flags.length }}
                </h3>
                <p v-if="!report.flags.length" class="mt-1 text-teal-800">
                    No discrepancies or escalations detected.
                </p>
                <div
                    v-for="flag in report.flags"
                    :key="flag.title"
                    class="mt-2 border-t border-slate-200 pt-2"
                >
                    <span
                        class="mr-1 inline-block rounded px-1.5 py-0.5 text-xs font-semibold"
                        :class="
                            flag.kind === 'Mismatch'
                                ? 'bg-amber-100 text-amber-950'
                                : 'bg-red-100 text-red-900'
                        "
                        >{{ flag.kind }}</span
                    >
                    <strong>{{ flag.title }}</strong>
                    <p class="mt-1 text-xs text-slate-700">
                        {{ flag.owner }} · {{ flag.action }}
                    </p>
                    <CorrectiveAction
                        v-if="editable"
                        :key="flag.issue"
                        :revision="revision"
                        :issue="flag.issue"
                        :leader="report.leader"
                        :entry="
                            escalations.find(
                                (e) =>
                                    !e.closedOn &&
                                    e.child === report?.childKey &&
                                    e.code === flag.code,
                            )
                        "
                    />
                </div>
                <p class="mt-2 text-xs text-slate-600">
                    Actions are recorded in the parent only. The child plan
                    stays unchanged.
                </p>
            </section>
            <section class="rounded-xl border border-teal-900/15 bg-white p-3">
                <div class="flex items-baseline justify-between">
                    <h3 class="font-bold">Tasks complete</h3>
                    <strong class="text-lg"
                        >{{ report.counts.complete ?? 0 }} /
                        {{ report.total }}</strong
                    >
                </div>
                <progress
                    class="h-2 w-full accent-teal-700"
                    aria-label="Completed tasks"
                    :max="report.total"
                    :value="report.counts.complete ?? 0"
                />
                <p class="mt-1 text-xs text-slate-600">
                    {{ report.counts.in_progress ?? 0 }} in progress ·
                    {{ report.counts.not_started ?? 0 }} pending ·
                    {{ report.counts.on_hold ?? 0 }} on hold
                </p>
                <div
                    v-for="metric in report.metrics"
                    :key="metric.label"
                    class="mt-3"
                >
                    <div class="flex flex-wrap justify-between gap-x-1">
                        <span>{{ metric.label }}</span
                        ><strong class="tabular-nums"
                            >{{ amount(metric, metric.current) }} /
                            {{ amount(metric, metric.target) }}</strong
                        >
                    </div>
                    <div
                        v-if="metric.target > 0"
                        class="mt-1 h-1.5 overflow-hidden rounded bg-slate-100"
                    >
                        <div
                            class="h-full rounded bg-teal-600"
                            :style="{
                                width:
                                    Math.min(
                                        100,
                                        (metric.current / metric.target) * 100,
                                    ) + '%',
                            }"
                        />
                    </div>
                    <p
                        v-if="metric.currency && metric.current < metric.target"
                        class="mt-1 text-xs text-amber-900"
                    >
                        {{ amount(metric, metric.target - metric.current) }}
                        below target
                    </p>
                </div>
            </section>
            <section>
                <h3 class="mb-2 font-bold">
                    Risks ·
                    {{ risks.filter((r) => r.status === 'immediate').length }}
                    immediate of {{ risks.length }}
                </h3>
                <details
                    v-for="risk in risks"
                    :key="risk.id"
                    class="border-t border-teal-900/10 py-1.5"
                >
                    <summary class="cursor-pointer">
                        <span
                            class="mr-1 inline-block rounded px-1.5 py-0.5 text-xs font-semibold"
                            :class="
                                risk.status === 'immediate'
                                    ? 'bg-red-100 text-red-900'
                                    : risk.status === 'resolved'
                                      ? 'bg-teal-100 text-teal-900'
                                      : 'bg-amber-100 text-amber-950'
                            "
                            >{{ statusNames[risk.status ?? ''] ?? 'Unrated' }} ·
                            {{ risk.id }}</span
                        >{{ risk.title }}
                    </summary>
                    <p class="mt-1 pl-4 text-slate-700">
                        <strong v-if="risk.review_day"
                            >Day {{ risk.review_day }} · </strong
                        >{{
                            risk.target_or_threshold || 'No response recorded.'
                        }}
                    </p>
                </details>
            </section>
            <section>
                <h3 class="mb-2 font-bold">Summary &amp; Forecast</h3>
                <p
                    v-if="outlook"
                    class="mb-2 rounded-lg border-l-4 border-teal-700 bg-white p-2 font-semibold"
                >
                    {{ outlook }}
                </p>
                <p
                    v-if="pastDates"
                    class="mb-2 text-xs font-semibold text-amber-900"
                >
                    The notes below refer to earlier days. Verify those
                    commitments with the project lead.
                </p>
                <p
                    v-for="[heading, lines] in report.forecast"
                    :key="heading"
                    class="mb-2"
                >
                    <strong class="mr-1 text-teal-800">{{ heading }}</strong
                    >{{ lines.join(' ') }}
                </p>
            </section>
        </div>
    </aside>
</template>
