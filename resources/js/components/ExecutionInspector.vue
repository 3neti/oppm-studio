<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import type { ExecutionMapping } from '@/composables/executionGuide';
import type { GridData } from '@/composables/useGridInspection';
import { updateExecution } from '@/routes/studio';

const props = defineProps<{
    mapping: ExecutionMapping | null;
    plan: GridData;
    taskKeys: number[];
    objective: string;
}>();
const emit = defineEmits<{ close: []; saved: [] }>();
const initial = props.mapping ?? {};
const form = useForm({
    wig: initial.wig ?? '',
    outcome: initial.outcome ?? '',
    leads: [
        ...(initial.leads ??
            (initial.lead_metric ? [initial.lead_metric] : [])),
    ],
    task: initial.lead_task ?? 0,
    checks: (
        initial.checkpoints ?? (initial.checkpoint ? [initial.checkpoint] : [])
    ).map((c) => ({ ...c })),
    decision: initial.decision ?? '',
});
const tabs = ['WIG', 'Leads', 'Checkpoints', 'Decision'] as const;
const tab = ref<(typeof tabs)[number]>('WIG');
const active = ref(0);
const unit = (props.plan.periodDays ?? 1) > 1 ? 'Period' : 'Day';
const selected = computed(() =>
    tab.value === 'WIG'
        ? [form.outcome]
        : tab.value === 'Leads'
          ? form.leads
          : tab.value === 'Checkpoints'
            ? [form.checks[active.value]?.metric]
            : [],
);
function add(metric = props.plan.dashboard[0].label) {
    if (form.checks.length >= 12) {
        return;
    }

    active.value = form.checks.length;
    form.checks.push({
        metric,
        period: props.plan.days,
        target:
            props.plan.dashboard.find((m) => m.label === metric)?.target ?? 0,
    });
}
function pick(label: string) {
    if (tab.value === 'WIG') {
        form.outcome = label;
    }

    if (tab.value === 'Leads' && label !== form.outcome) {
        form.leads = form.leads.includes(label)
            ? form.leads.filter((l) => l !== label)
            : [...form.leads, label];
    }

    if (tab.value === 'Checkpoints') {
        const cp = form.checks[active.value];

        if (cp) {
            cp.metric = label;
        } else {
            add(label);
        }
    }
}
function submit() {
    const execution: ExecutionMapping = {};

    if (form.wig.trim()) {
        execution.wig = form.wig.trim();
    }

    if (form.outcome) {
        execution.outcome = form.outcome;
    }

    if (form.leads.length) {
        execution.leads = form.leads;
    }

    if (form.task) {
        execution.lead_task = form.task;
    }

    if (form.checks.length) {
        execution.checkpoints = form.checks;
    }

    if (form.decision.trim()) {
        execution.decision = form.decision.trim();
    }

    form.transform(() => ({ execution })).patch(updateExecution.url(), {
        preserveScroll: true,
        onSuccess: () => emit('saved'),
    });
}
defineExpose({
    tab,
    selected,
    pick,
    task: computed(() => form.task),
    period: computed(() => form.checks[active.value]?.period),
    pickPeriod: (period: number) => {
        if (!form.checks.length) {
            add();
        }

        form.checks[active.value].period = period;
    },
    pickTask: (key: number) => (form.task = key),
    canClose: () =>
        !form.processing &&
        (!form.isDirty || window.confirm('Discard Execution Map edits?')),
});
</script>
<template>
    <aside
        id="execution-map"
        aria-label="Execution Map inspector"
        class="shrink-0 overflow-auto bg-[#f5faf7] p-4 text-sm text-[#123d35] max-lg:max-h-[45%] lg:w-96"
    >
        <form class="grid gap-4" @submit.prevent="submit">
            <h2 class="text-lg font-bold">Execution Map inspector</h2>
            <div class="flex rounded-lg bg-teal-900/10 p-1 text-xs font-bold">
                <button
                    v-for="t in tabs"
                    :key="t"
                    type="button"
                    :aria-pressed="tab === t"
                    class="min-h-10 flex-1 rounded-md px-1 aria-pressed:bg-teal-800 aria-pressed:text-white"
                    @click="tab = t"
                >
                    {{ t }}
                </button>
            </div>
            <template v-if="tab === 'WIG'">
                <label
                    >Wildly Important Goal<textarea
                        v-model="form.wig"
                        maxlength="180"
                        rows="4"
                        :placeholder="objective"
                    />
                </label>
                <p>
                    Leave blank to use the project objective. Select the outcome
                    on the dashboard or below.
                </p>
                <label
                    >Outcome metric<select v-model="form.outcome">
                        <option value="">No metric</option>
                        <option v-for="m in plan.dashboard" :key="m.label">
                            {{ m.label }}
                        </option>
                    </select></label
                >
            </template>
            <template v-if="tab === 'Leads'">
                <p>
                    Select dashboard rows for lead measures and a task row for
                    supporting activity.
                </p>
                <label
                    v-for="m in plan.dashboard"
                    :key="m.label"
                    class="flex items-center gap-2"
                    ><input
                        type="checkbox"
                        v-model="form.leads"
                        :value="m.label"
                        :disabled="
                            m.label === form.outcome &&
                            !form.leads.includes(m.label)
                        "
                    />{{ m.label }}
                    {{ m.label === form.outcome ? '· outcome' : '' }}</label
                >
                <label
                    >Supporting task<select v-model="form.task">
                        <option :value="0">No task</option>
                        <option
                            v-for="(row, i) in plan.rows"
                            :key="taskKeys[i]"
                            :value="taskKeys[i] + 1"
                        >
                            {{ i + 1 }} · {{ row.title }}
                        </option>
                    </select></label
                >
                <p>
                    Task completion tracks activity. Choose measures you expect
                    to influence the outcome.
                </p>
            </template>
            <template v-if="tab === 'Checkpoints'">
                <p>
                    Choose a dashboard row and timeline column on the sheet for
                    the active checkpoint. Enter its target below.
                </p>
                <fieldset
                    v-for="(cp, i) in form.checks"
                    :key="i"
                    class="min-w-0 rounded-lg border p-3"
                    :class="
                        active === i
                            ? 'border-teal-700 bg-teal-50'
                            : 'border-slate-300'
                    "
                    @focusin="active = i"
                    @click="active = i"
                >
                    <legend>Checkpoint {{ i + 1 }}</legend>
                    <select
                        v-model="cp.metric"
                        :aria-label="'Metric ' + (i + 1)"
                    >
                        <option v-for="m in plan.dashboard" :key="m.label">
                            {{ m.label }}
                        </option>
                    </select>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <label
                            >Target<input
                                v-model.number="cp.target"
                                required
                                type="number"
                                min="0"
                                max="999999999" /></label
                        ><label
                            >{{ unit
                            }}<input
                                v-model.number="cp.period"
                                required
                                type="number"
                                min="1"
                                :max="plan.days"
                        /></label>
                    </div>
                    <button
                        type="button"
                        class="mt-2 underline"
                        @click.stop="
                            form.checks.splice(i, 1);
                            active = 0;
                        "
                    >
                        Remove checkpoint
                    </button>
                </fieldset>
                <button
                    type="button"
                    class="rounded-md border p-2"
                    :disabled="form.checks.length >= 12"
                    @click="add()"
                >
                    Add checkpoint
                </button>
            </template>
            <template v-if="tab === 'Decision'"
                ><label
                    >Board decision<textarea
                        v-model="form.decision"
                        maxlength="180"
                        rows="5"
                        placeholder="What decision do you need today?"
                    />
                </label>
                <p>
                    This question appears on the audience screen at step 7.
                </p></template
            >
            <p v-if="form.hasErrors" role="alert" class="text-red-800">
                {{ Object.values(form.errors)[0] }}
            </p>
            <div class="flex gap-4">
                <button
                    type="submit"
                    class="rounded-lg bg-teal-800 px-4 py-3 font-bold text-white"
                    :disabled="form.processing"
                >
                    Save map</button
                ><button
                    type="button"
                    :disabled="form.processing"
                    @click="emit('close')"
                >
                    Cancel
                </button>
            </div>
        </form>
    </aside>
</template>
<style scoped>
select,
textarea,
input[type='number'] {
    display: block;
    width: 100%;
    border: 1px solid #91aba4;
    border-radius: 6px;
    padding: 8px;
    margin-top: 4px;
    background: white;
    font-weight: 400;
}
label,
legend {
    font-weight: 600;
}
button:enabled {
    cursor: pointer;
}
</style>
