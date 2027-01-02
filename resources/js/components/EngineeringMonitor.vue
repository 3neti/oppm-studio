<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    approveRecovery,
    trackRecovery,
    engineeringPlan,
    recordEffort,
    recoveryPlan,
    forecastEngineering,
} from '@/composables/engineeringForecast';
import type {
    EffortEntry,
    MonthlyReport,
} from '@/composables/engineeringForecast';
import type { GridData } from '@/composables/useGridInspection';
import { readReports, writeReports } from '@/lib/engineeringReports';
const props = defineProps<
    Pick<GridData, 'rows' | 'risks' | 'roles'> & { identity: string }
>();
const plan = computed(() => engineeringPlan(props.rows));
const dialog = ref<HTMLDialogElement>();
const month = ref(14);
const sample = ref(false);
const blank = () => [
    { actual: '', remaining: '' },
    { actual: '', remaining: '' },
];
const entries = ref<EffortEntry[]>(blank());
function simulate(late: boolean) {
    month.value = 14;
    sample.value = true;
    entries.value = [
        { actual: late ? 8 : 9, remaining: late ? 1 : 0 },
        { actual: late ? 1 : 2, remaining: late ? 5 : 4 },
    ];
}
const forecast = computed(() =>
    forecastEngineering(plan.value ?? [], month.value, entries.value),
);
const result = computed(() => forecast.value.result);
const fmt = (n: number) => Number(n.toFixed(2));
const signed = (n: number) => (n > 0 ? '+' : '') + fmt(n);
const openRisks = computed(() =>
    props.risks.filter((r) => r.status !== 'resolved'),
);

const reports = ref<MonthlyReport[]>([]);
const tracking = computed(() => trackRecovery(reports.value));
const owners = ref(['', '']);
const basis = ref('');
const canApprove = computed(
    () =>
        !sample.value &&
        month.value < 16 &&
        existing.value &&
        existing.value === reports.value.at(-1) &&
        JSON.stringify(entries.value) ===
            JSON.stringify(existing.value.entries),
);
function changeApproval(withdraw = false) {
    try {
        if (
            withdraw &&
            !window.confirm(
                'Withdraw this recovery and remove its owner assignments? Monthly reports will remain.',
            )
        ) {
            return;
        }

        if (!withdraw && !canApprove.value) {
            return;
        }

        const next = withdraw
            ? reports.value.map((r) => {
                  const copy = { ...r };
                  delete copy.approval;

                  return copy;
              })
            : approveRecovery(
                  reports.value,
                  month.value,
                  entries.value,
                  savings.value,
                  owners.value,
                  basis.value,
              );
        writeReports(projectKey.value, reports.value, next);
        reports.value = next;
        message.value = withdraw
            ? 'Recovery withdrawn. Reports retained.'
            : 'Recovery approved. Enter the next monthly report to track execution.';
    } catch (e) {
        message.value =
            e instanceof Error ? e.message : 'Could not save approval.';
    }
}
const message = ref('');
const savings = ref<(number | string)[]>([0, 0]);
const recovery = computed(() =>
    result.value
        ? recoveryPlan(month.value, entries.value, savings.value)
        : null,
);
const existing = computed(() =>
    reports.value.find((r) => r.month === month.value),
);
const projectKey = computed(() => JSON.stringify([props.identity, plan.value]));
watch(
    [entries, month],
    () => {
        message.value = '';
        savings.value = [0, 0];
    },
    { deep: true, flush: 'sync' },
);
watch(
    savings,
    () => {
        owners.value = ['', ''];
        basis.value = '';
    },
    { deep: true },
);
function openMonitor() {
    try {
        reports.value = readReports(projectKey.value);
        message.value = '';
    } catch {
        reports.value = [];
        message.value = 'Browser history unavailable. Check site storage.';
    }

    dialog.value?.showModal();
}
function loadReport(r: MonthlyReport) {
    month.value = r.month;
    sample.value = false;
    entries.value = r.entries.map((e) => ({ ...e }));
}
function saveReport() {
    if (sample.value || !plan.value) {
        return;
    }

    try {
        const next = recordEffort(
            plan.value,
            reports.value,
            month.value,
            entries.value,
        );

        if (
            existing.value &&
            !window.confirm(
                'Replace the saved report and forecast for Month ' +
                    month.value +
                    '?',
            )
        ) {
            return;
        }

        writeReports(projectKey.value, reports.value, next);
        reports.value = next;
        message.value = 'Saved Month ' + month.value + ' on this browser.';
    } catch (e) {
        message.value =
            e instanceof Error && !(e instanceof DOMException)
                ? e.message
                : 'Could not save. Check browser storage.';
    }
}
</script>
<template>
    <div v-if="plan" class="shrink-0">
        <button
            type="button"
            class="rounded border border-teal-700 px-3 py-2 text-xs font-semibold text-teal-900"
            @click="openMonitor()"
        >
            Engineering effort
        </button>
        <dialog
            ref="dialog"
            aria-label="Engineering effort"
            class="m-auto max-h-[92dvh] w-[min(44rem,94vw)] overflow-auto rounded-2xl bg-white text-sm text-slate-800 shadow-xl backdrop:bg-slate-950/50"
            @keydown.stop
        >
            <div class="space-y-4 p-4 sm:p-6">
                <header class="flex items-start justify-between gap-2">
                    <div>
                        <p class="font-semibold text-teal-800">
                            OPTION B · TWO ENGINEERS
                        </p>
                        <h2 class="text-xl font-bold">
                            Can we still demonstrate in Month 24?
                        </h2>
                    </div>
                    <button
                        type="button"
                        class="rounded border px-2 py-1"
                        @click="dialog?.close()"
                    >
                        Close
                    </button>
                </header>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="(label, i) in [
                            'On-plan sample',
                            'Delayed sample',
                            'Clear inputs',
                        ]"
                        :key="label"
                        class="rounded border border-teal-700 px-3 py-2 font-medium text-teal-900"
                        type="button"
                        @click="
                            i === 2
                                ? ((entries = blank()), (sample = false))
                                : simulate(i === 1)
                        "
                    >
                        {{ label }}
                    </button>
                </div>
                <p class="text-xs">
                    {{
                        sample
                            ? 'Simulation · Sample data only. Clear before entering actuals.'
                            : 'Cumulative report · Save explicitly to keep this month in this browser.'
                    }}
                    The plan stays unchanged.
                </p>
                <label class="font-semibold"
                    >Through end of
                    <select
                        v-model.number="month"
                        class="rounded border p-1"
                        @change="
                            entries = blank();
                            sample = false;
                        "
                    >
                        <option v-for="m in 8" :key="m" :value="m + 8">
                            Month {{ m + 8 }}
                        </option>
                    </select></label
                >
                <p>
                    Enter cumulative effort spent and a fresh estimate of
                    unfinished work in engineer-months. One engineer working
                    full time for one month equals 1.
                </p>
                <div
                    class="grid grid-cols-[1.6fr_0.8fr_1fr_1fr] items-center gap-2 text-xs sm:text-sm"
                >
                    <strong>Activity</strong><strong>Planned</strong
                    ><strong>Actual</strong><strong>Remaining</strong>
                    <template v-for="(entry, i) in entries" :key="i">
                        <span>{{ i ? 'Evidence' : 'Development' }}</span
                        ><span>{{ forecast.planned[i] }}</span>
                        <input
                            v-for="field in ['actual', 'remaining'] as const"
                            :key="field"
                            v-model.number="entry[field]"
                            :aria-label="
                                (i ? 'Evidence' : 'Development') + ' ' + field
                            "
                            type="number"
                            step="any"
                            min="0"
                            class="min-w-0 rounded border border-slate-400 p-2"
                        />
                    </template>
                </div>
                <div aria-live="polite">
                    <section
                        v-if="result"
                        class="space-y-2 rounded-xl p-4"
                        :class="
                            result.demo > 24 ||
                            result.overCapacity ||
                            result.developmentLate ||
                            result.effortDelta > 0
                                ? 'bg-amber-50 text-amber-950'
                                : 'bg-teal-50 text-teal-950'
                        "
                    >
                        <h3 class="text-lg font-bold">
                            {{
                                result.overCapacity
                                    ? 'Check reported capacity'
                                    : result.demo > 24
                                      ? 'Month 24 at risk · earliest M' +
                                        result.demo
                                      : result.developmentLate
                                        ? 'Development handoff at risk'
                                        : 'Month 24 fits engineering capacity'
                            }}
                        </h3>
                        <p>
                            {{ fmt(result.actual) }} actual vs
                            {{ forecast.planned[0] + forecast.planned[1] }}
                            planned ({{ signed(result.variance) }}).
                            {{ fmt(result.remaining) }} remaining vs
                            {{ result.capacity }} available through M16.
                        </p>
                        <p v-if="result.overCapacity">
                            Actual effort exceeds two engineers or predates the
                            evidence window. Verify the report before relying on
                            the forecast.
                        </p>
                        <p v-if="result.developmentLate">
                            Development misses M14. Confirm the evidence handoff
                            before relying on the date.
                        </p>
                        <p v-if="result.effortDelta > 0">
                            Estimated total effort exceeds the 15 engineer-month
                            budget by {{ fmt(result.effortDelta) }}. Recheck
                            costs before committing.
                        </p>
                        <p v-if="result.demo > 24">
                            Work runs to M{{ result.finish }} at full capacity.
                            Recover
                            {{ fmt(result.remaining - result.capacity) }}
                            engineer-months by M16 or move the demo. Preserve
                            review and clearance.
                        </p>
                        <p v-else-if="!result.remaining">
                            Both activities reported complete. Verify the
                            evidence before review.
                        </p>
                        <p v-else>
                            {{ fmt(result.capacity - result.remaining) }}
                            engineer-months of spare capacity. Keep the M17
                            review slot.
                        </p>
                    </section>
                    <p v-else>
                        Enter all four nonnegative values to forecast.
                        Unreported effort is unknown.
                    </p>
                </div>
                <div class="space-y-2">
                    <button
                        type="button"
                        :disabled="
                            sample ||
                            !result ||
                            result.overCapacity ||
                            !!existing?.approval
                        "
                        class="rounded bg-teal-900 px-3 py-2 font-semibold text-white disabled:opacity-40"
                        @click="saveReport"
                    >
                        {{ existing ? 'Replace' : 'Save' }} Month
                        {{ month }} report
                    </button>
                    <p role="status">{{ message }}</p>
                    <p class="text-xs">
                        Reports stay in this browser until you clear site data
                        or use Clear my data. Plans with the same project,
                        leader, start and allocation share history. YAML
                        excludes reports, recovery approvals and trials.
                    </p>
                </div>
                <section
                    v-if="reports.length"
                    aria-label="Forecast history"
                    class="space-y-2"
                >
                    <h3 class="font-bold">
                        Forecast history · cumulative effort
                    </h3>
                    <table class="w-full text-left text-xs sm:text-sm">
                        <thead>
                            <tr>
                                <th>Open</th>
                                <th>Plan</th>
                                <th>Actual</th>
                                <th>Left</th>
                                <th>Demo</th>
                                <th>Shift</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(r, i) in reports"
                                :key="r.month"
                                class="border-t border-slate-200"
                            >
                                <td>
                                    <button
                                        type="button"
                                        class="py-2 font-bold text-teal-800 underline"
                                        @click="loadReport(r)"
                                    >
                                        M{{ r.month }}
                                    </button>
                                </td>
                                <td>{{ fmt(r.planned) }}</td>
                                <td>{{ fmt(r.actual) }}</td>
                                <td>{{ fmt(r.remaining) }}</td>
                                <td>M{{ r.demo }}</td>
                                <td>
                                    {{
                                        i
                                            ? signed(
                                                  r.demo - reports[i - 1].demo,
                                              ) + ' mo'
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
                <section
                    v-if="tracking"
                    aria-label="Approved recovery"
                    class="space-y-3 rounded-xl border border-teal-700 p-3"
                >
                    <p class="text-xs font-bold text-teal-800">
                        APPROVED RECOVERY · M{{ tracking.baseline.month }}
                        REPORT
                    </p>
                    <h3 class="text-lg font-bold" aria-live="polite">
                        {{ tracking.status }}
                    </h3>
                    <p>
                        Baseline M{{ tracking.baseline.demo }} · Latest M{{
                            tracking.latest.month
                        }}
                        report forecasts M{{ tracking.latest.demo }} · Target
                        M24
                    </p>
                    <p class="wrap-anywhere">{{ tracking.approval.basis }}</p>
                    <div
                        v-for="(owner, i) in tracking.approval.owners"
                        :key="i"
                        class="rounded-lg bg-slate-50 p-2"
                    >
                        <strong
                            >{{ i ? 'Evidence' : 'Development' }} ·
                            {{ owner }}</strong
                        >
                        <p v-if="tracking.approval.savings[i]">
                            Accountable for
                            {{ fmt(tracking.approval.savings[i]) }}
                            engineer-months of savings
                        </p>
                        <p v-else>
                            Accountable for delivery within the approved
                            allocation.
                        </p>
                        <table class="mt-1 w-full text-left text-xs">
                            <thead>
                                <tr>
                                    <th>Month</th>
                                    <th>Approved</th>
                                    <th>Actual</th>
                                    <th>Variance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="phase in tracking.phases"
                                    :key="phase.month"
                                    class="border-t border-slate-200"
                                >
                                    <td class="py-1">M{{ phase.month }}</td>
                                    <td>
                                        {{ fmt(i ? phase.docs : phase.dev) }}
                                    </td>
                                    <td>
                                        {{
                                            phase.actual
                                                ? fmt(phase.actual[i])
                                                : '—'
                                        }}
                                    </td>
                                    <td>
                                        {{
                                            phase.actual
                                                ? signed(
                                                      phase.actual[i] -
                                                          (i
                                                              ? phase.docs
                                                              : phase.dev),
                                                  )
                                                : '—'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="tracking.updated">
                        {{ tracking.complete ? 'Reported' : 'Estimated' }}
                        savings · {{ fmt(tracking.savings) }} of
                        {{ fmt(tracking.target) }} engineer-months against the
                        baseline estimate.
                    </p>
                    <p class="text-xs">
                        Monthly actuals require consecutive reports. Effort
                        alone cannot verify scope, costs or clearance. Keep
                        independent review and the go/no-go decision.
                    </p>
                    <button
                        type="button"
                        class="font-semibold underline"
                        @click="changeApproval(true)"
                    >
                        Withdraw recovery
                    </button>
                </section>
                <section
                    v-if="
                        !tracking &&
                        result &&
                        !result.overCapacity &&
                        (result.demo > 24 || result.effortDelta > 0)
                    "
                    aria-label="Recovery trial"
                    class="space-y-3 rounded-xl border border-slate-300 p-3"
                >
                    <h3 class="font-bold">Recover Month 24 · what if?</h3>
                    <p>
                        Moving work between two engineers alone cannot close the
                        gap. Enter potential savings in engineer-months from
                        deferring optional features or reusing verified
                        evidence. Keep all required checks.
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="(name, i) in [
                                'Development savings',
                                'Evidence savings',
                            ]"
                            :key="name"
                            >{{ name
                            }}<input
                                v-model.number="savings[i]"
                                type="number"
                                min="0"
                                step="any"
                                :max="entries[i].remaining"
                                class="block w-full rounded border border-slate-400 p-2"
                        /></label>
                    </div>
                    <div aria-live="polite">
                        <p v-if="!recovery">
                            Enter savings between zero and the remaining work
                            for each activity.
                        </p>
                        <template v-else-if="recovery.feasible">
                            <strong class="text-teal-900"
                                >M24 fits conditionally ·
                                {{ fmt(recovery.effort) }} of 15
                                engineer-months</strong
                            >
                            <p
                                v-for="phase in recovery.split"
                                :key="phase.month"
                            >
                                M{{ phase.month }} ·
                                {{ fmt(phase.dev) }} development +
                                {{ fmt(phase.docs) }} evidence
                            </p>
                            <p>
                                Confirm the revised handoff, scope and cost with
                                the project lead and independent reviewer before
                                relying on M24.
                            </p>
                        </template>
                        <p v-else-if="result.actual > 15">
                            Recorded effort already exceeds 15 engineer-months.
                            Review costs before committing.
                        </p>
                        <p v-else>
                            Find at least {{ fmt(recovery.gap) }} more
                            engineer-months of savings or revisit the date and
                            scope.
                        </p>
                    </div>
                    <div v-if="recovery?.feasible" class="space-y-3">
                        <template v-if="canApprove">
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label
                                    v-for="(label, i) in [
                                        'Development owner',
                                        'Evidence owner',
                                    ]"
                                    :key="label"
                                    >{{ label }}
                                    <select
                                        v-model="owners[i]"
                                        class="block w-full rounded border bg-white p-2"
                                    >
                                        <option disabled value="">
                                            Choose accountable role
                                        </option>
                                        <option
                                            v-for="role in roles"
                                            :key="role.code"
                                            :value="
                                                role.name +
                                                ' (' +
                                                role.code +
                                                ')'
                                            "
                                        >
                                            {{ role.name }}
                                        </option>
                                    </select></label
                                >
                            </div>
                            <label class="block"
                                >How will the savings be verified?
                                <textarea
                                    v-model.trim="basis"
                                    maxlength="300"
                                    rows="2"
                                    class="block w-full rounded border bg-white p-2"
                                ></textarea>
                            </label>
                            <button
                                type="button"
                                :disabled="!basis || owners.some((o) => !o)"
                                class="rounded bg-teal-900 px-3 py-2 font-semibold text-white disabled:opacity-40"
                                @click="changeApproval()"
                            >
                                Approve recovery
                            </button>
                            <p class="text-xs">
                                Save the revised allocation and accountable
                                roles in this browser. Original task dates, RACI
                                and reported forecasts stay unchanged.
                            </p>
                        </template>
                        <p v-else>
                            Approval requires the latest saved report before
                            M16. Samples cannot be approved.
                        </p>
                    </div>
                    <p class="text-xs">
                        No overtime or added spending. Without verified savings,
                        keep the M{{ result.demo }} engineering forecast. This
                        trial never changes a report.
                    </p>
                </section>
                <p class="text-xs">
                    Assumes two available engineers, interchangeable work, no
                    overtime and eight months from evidence completion to the
                    demonstration. The forecast cannot confirm budget or
                    clearance.
                </p>
                <details>
                    <summary class="cursor-pointer font-semibold">
                        {{ openRisks.length }} open risks · Review before
                        committing
                    </summary>
                    <p v-for="risk in openRisks" :key="risk.id" class="mt-2">
                        M{{ risk.review_day }} · {{ risk.title }}
                    </p>
                </details>
            </div>
        </dialog>
    </div>
</template>
