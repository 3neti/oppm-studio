<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    capacityForecast,
    resourcePlanAt,
    revisedBudget,
    approveResourcePlan,
    saveResourceReport,
    resourceStatus,
    recoveryException,
    escalateRecovery,
} from '@/composables/resourcePlan';
import type {
    ResourceHistory,
    ResourcePlan,
    Work,
} from '@/composables/resourcePlan';
import type { GridData } from '@/composables/useGridInspection';
import ResourceAgent from './ResourceAgent.vue';

const props = defineProps<
    Pick<GridData, 'rows' | 'roles' | 'days' | 'dates'> & {
        project: string;
        problem: string;
        history: ResourceHistory | null;
    }
>();
const emit = defineEmits<{
    close: [];
    save: [value: ResourceHistory | null];
}>();
const unit = ref('person-hours'),
    capacity = ref(1);
const choices = ref(
    props.rows.map((t) => ({
        enabled: false,
        budget: 0,
        owner:
            props.roles.find((r) => t.raci[r.code]?.includes('A'))?.code ?? '',
    })),
);
const plan = computed<ResourcePlan>(
    () =>
        props.history?.plan ?? {
            unit: unit.value.trim(),
            capacity: capacity.value,
            deadline: props.days,
            tasks: choices.value.flatMap((c, i) =>
                c.enabled
                    ? [
                          {
                              index: i,
                              title: props.rows[i].title,
                              start: props.rows[i].start_month,
                              end: props.rows[i].end_month,
                              budget: c.budget,
                              owner: c.owner,
                          },
                      ]
                    : [],
            ),
        },
);
const initial = computed(() => {
    try {
        return capacityForecast(plan.value, {
            period: 0,
            work: plan.value.tasks.map((t) => ({
                actual: 0,
                remaining: t.budget,
            })),
        });
    } catch {
        return null;
    }
});
const fmt = (n: number) => Number(n.toFixed(2));
const error = ref(''),
    basis = ref('');
const period = ref(1),
    work = ref<Work[]>([]),
    savings = ref<number[]>([]);
const saved = computed(() =>
    props.history ? resourceStatus(props.history) : null,
);
const spent = ref<number | string>('');
const extraWorked = ref<number | string>('');
const issue = computed(() =>
    props.history ? recoveryException(props.history) : null,
);
const action = ref('');
const due = ref(1);
watch(
    issue,
    (value) => {
        action.value = value?.action ?? '';
        due.value = value?.due ?? 1;
    },
    { immediate: true },
);
function escalate() {
    const state = props.history;
    const owners = state?.approval?.funding;

    if (!state || !owners || !issue.value) {
        return;
    }

    emit(
        'save',
        escalateRecovery(state, {
            period: issue.value.period,
            due: due.value,
            action: action.value,
            responsible: owners.responsible,
            accountable: owners.accountable,
        }),
    );
}
function selectPeriod(p: number) {
    period.value = p;
    const row = props.history?.reports.find((r) => r.period === p);
    spent.value = row?.execution?.spent ?? '';
    extraWorked.value = row?.execution?.extraWorked ?? '';
    work.value = plan.value.tasks.map((_, i) =>
        row ? { ...row.work[i] } : { actual: NaN, remaining: NaN },
    );
    savings.value = plan.value.tasks.map(() => 0);
    error.value = '';
    basis.value = '';
}
watch(
    () => props.history,
    () => selectPeriod(props.history?.reports.at(-1)?.period ?? 1),
    { immediate: true },
);
function run(action: () => void) {
    try {
        error.value = '';
        action();
    } catch (e) {
        error.value = (e as Error).message;
    }
}
function create() {
    capacityForecast(plan.value, {
        period: 0,
        work: plan.value.tasks.map((t) => ({ actual: 0, remaining: t.budget })),
    });
    emit('save', { plan: plan.value, reports: [] });
}
function report() {
    const state = props.history!;
    const next = saveResourceReport(state, {
        period: period.value,
        work: work.value,
        ...(state.approval?.funding && period.value > state.approval.period
            ? {
                  execution: {
                      spent:
                          typeof spent.value === 'number' ? spent.value : NaN,
                      extraWorked:
                          typeof extraWorked.value === 'number'
                              ? extraWorked.value
                              : NaN,
                  },
              }
            : {}),
    });

    if (
        state.reports.some((r) => r.period === period.value) &&
        !confirm('Replace this saved report?')
    ) {
        return;
    }

    emit('save', next);
}
const trial = computed(() => {
    const last = saved.value?.latest;

    if (!last || props.history?.approval || saved.value?.current.feasible) {
        return null;
    }

    try {
        return capacityForecast(plan.value, last, savings.value);
    } catch {
        return null;
    }
});
function approve() {
    emit(
        'save',
        approveResourcePlan(props.history!, {
            period: period.value,
            savings: savings.value,
            basis: basis.value.trim(),
        }),
    );
}
const matches = computed(
    () =>
        period.value === saved.value?.latest.period &&
        JSON.stringify(work.value) === JSON.stringify(saved.value.latest.work),
);
function reset() {
    if (
        confirm(
            'Delete this browser’s resource plan, reports and approval? The OPPM stays unchanged.',
        )
    ) {
        emit('save', null);
    }
}
function withdraw() {
    if (confirm('Withdraw this recovery and retain the reports?')) {
        emit('save', { ...props.history!, approval: undefined });
    }
}
const funding = computed(() => props.history?.approval?.funding);
const proposed = computed(() => saved.value?.trial ?? trial.value);
const owner = (code: string) =>
    props.roles.find((r) => r.code === code)?.name ?? code;
</script>
<template>
    <aside
        aria-label="Resource planning"
        class="shrink-0 space-y-3 overflow-y-auto border-teal-900/15 bg-[#f5faf7] p-4 text-sm text-teal-950 max-lg:max-h-[50%] max-lg:border-t lg:w-[27rem] lg:border-l"
    >
        <header class="flex items-center justify-between">
            <h2 class="text-lg font-bold">Resource planning</h2>
            <button @click="emit('close')">Close</button>
        </header>
        <div
            v-if="initial && !saved"
            class="rounded-lg p-3"
            :class="initial.feasible ? 'bg-teal-100' : 'bg-amber-100'"
        >
            <strong
                >{{
                    initial.feasible
                        ? 'Planned effort fits'
                        : 'Check task deadlines'
                }}
                · P{{ initial.forecast }}</strong
            >
            <p>
                {{ fmt(initial.budget) }} {{ plan.unit }} across
                {{ plan.tasks.length }} tasks
            </p>
            <p v-for="i in initial.missed" :key="i">
                Task {{ plan.tasks[i].index + 1 }} misses P{{
                    plan.tasks[i].end
                }}
            </p>
        </div>
        <template v-if="!history">
            <p>
                Select tasks sharing one pool of interchangeable effort. Set a
                total allowance per task and capacity per period.
            </p>
            <div class="grid grid-cols-2 gap-2">
                <label>Effort unit<input v-model="unit" maxlength="26" /></label
                ><label
                    >Capacity per period<input
                        v-model.number="capacity"
                        type="number"
                        min="0"
                /></label>
            </div>
            <div
                v-for="(c, i) in choices"
                :key="i"
                class="rounded-lg border border-teal-900/15 bg-white p-2"
            >
                <label class="flex items-center gap-2"
                    ><input
                        type="checkbox"
                        v-model="c.enabled"
                        :aria-label="'Select task ' + (i + 1)"
                    />{{ i + 1 }}. {{ rows[i].title }}</label
                >
                <div v-if="c.enabled" class="mt-2 grid grid-cols-2 gap-2">
                    <label
                        >P{{ rows[i].start_month }}–{{
                            rows[i].end_month
                        }}
                        effort<input
                            type="number"
                            v-model.number="c.budget"
                            :aria-label="'Task ' + (i + 1) + ' effort'"
                    /></label>
                    <label
                        >Accountable<select
                            v-model="c.owner"
                            :aria-label="'Task ' + (i + 1) + ' owner'"
                        >
                            <option
                                v-for="r in roles"
                                :key="r.code"
                                :value="r.code"
                            >
                                {{ r.name }}
                            </option>
                        </select></label
                    >
                </div>
            </div>
            <button class="primary" @click="run(create)">
                Save resource plan
            </button>
        </template>
        <template v-else>
            <p>
                {{ saved?.capacity ?? plan.capacity }} {{ plan.unit }} per
                period · Target P{{ days }}
            </p>
            <section
                v-if="saved"
                aria-label="Resource forecast"
                class="space-y-1 rounded-lg p-3"
                :class="
                    saved.current.feasible &&
                    (!funding ||
                        saved.pending ||
                        (saved.execution && saved.execution.balance >= 0))
                        ? 'bg-teal-100'
                        : 'bg-amber-100'
                "
            >
                <strong>{{ saved.status }}</strong>
                <p>
                    P{{ saved.latest.period }} report · Forecast P{{
                        saved.current.forecast
                    }}
                </p>
                <p>
                    {{ fmt(saved.current.actual) }} actual vs
                    {{ fmt(saved.current.planned) }} planned ·
                    {{ fmt(saved.current.remaining) }} left
                </p>
                <p v-if="saved.current.over > 0">
                    {{ fmt(saved.current.over) }} {{ plan.unit }} over allowance
                </p>
                <p v-for="i in saved.current.missed" :key="i">
                    Task {{ plan.tasks[i].index + 1 }} misses P{{
                        plan.tasks[i].end
                    }}
                </p>
                <p v-if="saved.baseline && !saved.pending && !funding">
                    {{ saved.current.remaining ? 'Estimated' : 'Reported' }}
                    savings · {{ fmt(saved.saved) }} of
                    {{ fmt(saved.baseline.remaining - saved.trial!.remaining) }}
                    {{ plan.unit }}
                </p>
            </section>
            <section
                v-if="
                    funding && saved?.execution && saved.baseline && saved.trial
                "
                class="space-y-2 rounded-lg border border-slate-300 bg-white p-3"
                aria-label="Funded execution"
            >
                <h3 class="font-bold">
                    Option {{ funding.option }} · Execution through P{{
                        saved.latest.period
                    }}
                </h3>
                <div class="grid grid-cols-3 gap-2 rounded-md bg-slate-100 p-2">
                    <p>
                        Original<br /><b>P{{ saved.baseline.forecast }}</b>
                    </p>
                    <p>
                        Approved<br /><b>P{{ saved.trial.forecast }}</b>
                    </p>
                    <p>
                        Latest<br /><b>P{{ saved.current.forecast }}</b>
                    </p>
                </div>
                <p>
                    <b>{{
                        saved.execution.onSchedule
                            ? 'On schedule'
                            : 'Schedule still late'
                    }}</b>
                    · {{ fmt(saved.execution.worked) }} of
                    {{ fmt(saved.execution.planned) }} planned
                    {{ plan.unit }} worked since approval
                </p>
                <p>
                    Added staff · {{ fmt(saved.execution.extraWorked) }} of
                    {{ fmt(saved.execution.allowance) }} {{ plan.unit }} used to
                    date
                </p>
                <p>
                    Added funding · {{ funding.currency }}
                    {{ saved.execution.spent }} spent of
                    {{ funding.cost }} approved
                </p>
                <p>
                    {{ funding.currency }}
                    {{ Math.abs(saved.execution.balance) }}
                    {{
                        saved.execution.balance < 0
                            ? 'over budget'
                            : 'remaining'
                    }}
                </p>
                <p>
                    {{ owner(funding.responsible) }} ·
                    {{
                        saved.execution.onSchedule
                            ? 'Verify delivery and costs'
                            : 'Review missed tasks and reforecast'
                    }}
                    with {{ owner(funding.accountable) }}.
                </p>
            </section>
            <section
                v-if="funding && saved && (issue || history.escalation)"
                class="space-y-2 rounded-lg border border-amber-500 bg-amber-50 p-3"
                aria-label="Recovery exception"
            >
                <template v-if="history.escalation">
                    <h3 class="font-bold">
                        Escalated to {{ owner(history.escalation.accountable) }}
                    </h3>
                    <p>
                        P{{ history.escalation.period }} ·
                        {{ owner(history.escalation.responsible) }} responsible
                        · Review
                        {{
                            saved.latest.period > history.escalation.due
                                ? 'overdue'
                                : saved.latest.period === history.escalation.due
                                  ? 'due now'
                                  : 'due'
                        }}
                        P{{ history.escalation.due }}
                    </p>
                    <p class="break-words">{{ history.escalation.action }}</p>
                    <p class="text-xs">
                        Awaiting owner review · Recorded locally. No message
                        sent.
                    </p>
                </template>
                <template v-else-if="issue">
                    <h3 class="font-bold">
                        Recovery exception · P{{ issue.period }}
                    </h3>
                    <p v-for="gap in issue.gaps" :key="gap">{{ gap }}</p>
                    <p v-if="issue.unused">
                        Unused staffing ({{ plan.unit }}) · {{ issue.unused }}.
                        Cause unconfirmed.
                    </p>
                    <p v-if="!saved.current.feasible">
                        The forecast stays at P{{ saved.current.forecast }}
                        until the plan or actuals change.
                    </p>
                    <label class="block"
                        >Second intervention<textarea
                            v-model="action"
                            aria-label="Second intervention"
                            rows="5"
                            maxlength="600"
                            class="w-full rounded border bg-white p-2"
                        />
                    </label>
                    <label
                        >Review by<select
                            v-model.number="due"
                            aria-label="Review by"
                        >
                            <option
                                v-for="n in days - issue.period + 1"
                                :key="n"
                                :value="issue.period + n - 1"
                            >
                                P{{ issue.period + n - 1 }}
                            </option>
                        </select></label
                    >
                    <p>Responsible · {{ owner(funding.responsible) }}</p>
                    <p class="text-xs">
                        Locks reports through P{{ issue.period }}. Local record
                        only. No message sent.
                    </p>
                    <button
                        class="primary"
                        :disabled="!action.trim()"
                        @click="run(escalate)"
                    >
                        Escalate to {{ owner(funding.accountable) }}
                    </button>
                </template>
            </section>
            <section
                v-if="saved?.comparison.length"
                class="space-y-1 rounded-lg bg-white p-3"
            >
                <strong
                    >Since approval · P{{ saved.base!.period + 1
                    }}<template
                        v-if="saved.latest.period > saved.base!.period + 1"
                        >–P{{ saved.latest.period }}</template
                    ></strong
                >
                <table class="w-full text-left">
                    <thead>
                        <tr>
                            <th>Task</th>
                            <th>Approved</th>
                            <th>Actual</th>
                            <th>Variance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in saved.comparison" :key="row.task">
                            <td>{{ row.task }}</td>
                            <td>{{ fmt(row.approved) }}</td>
                            <td>{{ fmt(row.actual) }}</td>
                            <td>{{ fmt(row.variance) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <details :open="!saved || !matches">
                <summary class="cursor-pointer font-semibold">
                    Record cumulative effort
                </summary>
                <label
                    >Report period<select
                        :value="period"
                        @change="
                            selectPeriod(
                                Number(
                                    ($event.target as HTMLSelectElement).value,
                                ),
                            )
                        "
                    >
                        <option v-for="n in days" :key="n" :value="n">
                            P{{ n }} · {{ dates?.[n - 1] }}
                        </option>
                    </select></label
                >
                <div
                    v-for="(task, i) in plan.tasks"
                    :key="i"
                    class="my-2 rounded-lg bg-white p-2"
                >
                    <strong>{{ task.index + 1 }}. {{ task.title }}</strong>
                    <p>
                        {{ owner(task.owner) }} · {{ task.budget }}
                        {{ plan.unit }} · P{{ task.start }}–{{ task.end }}
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            >Actual<input
                                type="number"
                                v-model.number="work[i].actual"
                                :aria-label="
                                    'Task ' + (task.index + 1) + ' actual'
                                " /></label
                        ><label
                            >Remaining<input
                                type="number"
                                v-model.number="work[i].remaining"
                                :aria-label="
                                    'Task ' + (task.index + 1) + ' remaining'
                                "
                        /></label>
                    </div>
                </div>
                <fieldset
                    v-if="
                        history.approval?.funding &&
                        period > history.approval.period
                    "
                    class="my-3 space-y-2 rounded-lg bg-white p-3"
                >
                    <legend class="font-bold">
                        Since approval · cumulative
                    </legend>
                    <label
                        >Added staffing used ({{ plan.unit }})<input
                            type="number"
                            min="0"
                            step="any"
                            aria-label="Added staffing used"
                            v-model.number="extraWorked"
                    /></label>
                    <p>Include these units in the task actuals above.</p>
                    <label
                        >Added funding spent ({{
                            history.approval.funding.currency
                        }})<input
                            type="number"
                            min="0"
                            step="0.01"
                            aria-label="Added funding spent"
                            v-model.number="spent"
                    /></label>
                </fieldset>
                <button class="primary" @click="run(report)">
                    Save report
                </button>
            </details>
            <section
                v-if="funding && saved?.base && saved.baseline && saved.trial"
                class="space-y-2 rounded-lg border border-teal-700 bg-white p-4"
            >
                <h3 class="font-bold text-teal-900">
                    Option {{ funding.option }} approved · {{ funding.name }}
                </h3>
                <p>
                    Decision P{{ saved.base.period }} · Forecast P{{
                        saved.baseline.forecast
                    }}
                    → P{{ saved.trial.forecast }}
                </p>
                <p>
                    {{ funding.staffing }} · P{{ saved.base.period + 1 }}–P{{
                        plan.deadline
                    }}
                </p>
                <p>
                    Capacity · {{ plan.capacity }} → {{ saved.capacity }}
                    {{ plan.unit }} per period
                </p>
                <p>
                    Resource budget · {{ funding.currency }}
                    {{ funding.startingBudget }} + {{ funding.cost }} =
                    <b>{{ revisedBudget(funding) }}</b>
                </p>
                <p>
                    Responsible · {{ owner(funding.responsible)
                    }}<br />Accountable · {{ owner(funding.accountable) }}
                </p>
                <p>{{ funding.risk }} risk · {{ funding.reason }}</p>
            </section>
            <div v-if="saved" class="flex flex-wrap items-center gap-1">
                History
                <button
                    v-for="r in history.reports"
                    :key="r.period"
                    @click="selectPeriod(r.period)"
                >
                    P{{ r.period }} → P{{
                        capacityForecast(resourcePlanAt(history, r.period), r)
                            .forecast
                    }}
                </button>
            </div>
            <section
                v-if="
                    saved &&
                    matches &&
                    (!saved.current.feasible || history.approval)
                "
                class="space-y-2 rounded-lg border border-teal-800/20 bg-white p-3"
            >
                <h3 class="font-bold">
                    {{
                        history.approval
                            ? 'Approved recovery'
                            : 'Recovery trial'
                    }}
                </h3>
                <p v-if="history.approval">{{ history.approval.basis }}</p>
                <p v-else>
                    Test effort savings within the existing pool. Preserve
                    required scope and checks.
                </p>
                <ResourceAgent
                    v-if="!history.approval"
                    :history="history"
                    :roles="roles"
                    @save="emit('save', $event)"
                    :project="project"
                    @stage="
                        (values, note) => {
                            savings = values;
                            basis = note;
                        }
                    "
                />
                <div v-for="(t, i) in plan.tasks" :key="i">
                    <label
                        >Task {{ t.index + 1 }} · {{ owner(t.owner) }}
                        <span v-if="history.approval"
                            >· save {{ history.approval.savings[i] }}</span
                        >
                        <input
                            v-else
                            v-model.number="savings[i]"
                            type="number"
                            :aria-label="'Task ' + (t.index + 1) + ' savings'"
                    /></label>
                </div>
                <div v-if="proposed">
                    <strong
                        >{{
                            proposed.feasible
                                ? 'Fits capacity'
                                : 'Shortfall remains'
                        }}
                        · P{{ proposed.forecast }}</strong
                    >
                    <p>
                        {{ fmt(proposed.actual + proposed.remaining) }} of
                        {{ fmt(proposed.budget) }} {{ plan.unit }}
                    </p>
                    <details>
                        <summary class="cursor-pointer font-semibold">
                            Allocation by period
                        </summary>
                        <div
                            v-for="row in proposed.allocation"
                            :key="row.period"
                        >
                            P{{ row.period }} ·
                            {{
                                row.amounts
                                    .map(
                                        (n, i) =>
                                            'T' +
                                            (plan.tasks[i].index + 1) +
                                            ' ' +
                                            fmt(n),
                                    )
                                    .join(' / ')
                            }}
                        </div>
                    </details>
                </div>
                <p v-else>Check savings against remaining effort.</p>
                <button v-if="history.approval && !funding" @click="withdraw">
                    Withdraw recovery
                </button>
                <template v-else-if="!history.approval && trial?.feasible"
                    ><label
                        >Verification plan<textarea
                            v-model="basis"
                            maxlength="300"
                        /></label
                    ><button class="primary" @click="run(approve)">
                        Approve recovery
                    </button></template
                >
            </section>
            <button @click="reset">Delete resource plan</button>
        </template>
        <p role="alert" class="text-red-800">{{ error || problem }}</p>
        <p class="text-xs">
            P = timeline period. Planned effort is spread evenly. Forecast
            assumes flexible staffing and a delay to any selected task delays
            the target equally. Check dependencies, costs and results
            separately.
        </p>
        <p class="text-xs">
            Stored in this browser for matching project, leader, dates and
            tasks. Clear my data removes reports. Export YAML to take a copy to
            another browser.
        </p>
    </aside>
</template>
<style scoped>
input:not([type='checkbox']),
select,
textarea {
    display: block;
    width: 100%;
    border: 1px solid #97b0ab;
    border-radius: 6px;
    background: white;
    padding: 5px;
}
button {
    border: 1px solid #80a7a0;
    border-radius: 6px;
    padding: 5px 9px;
    background: white;
}
.primary {
    background: #07594b;
    color: white;
}
</style>
