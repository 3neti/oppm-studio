<script setup lang="ts">
import { computed, ref, watch, nextTick } from 'vue';
import {
    resourcePrompt,
    approveResourcePlan,
    revisedBudget,
    alternativesPrompt,
    compareRecoveries,
    previewResourceProposal,
} from '@/composables/resourcePlan';
import type { ResourceHistory } from '@/composables/resourcePlan';
const props = defineProps<{
    project: string;
    history: ResourceHistory;
    roles: { code: string; name: string }[];
}>();
const emit = defineEmits<{
    save: [value: ResourceHistory];
    stage: [savings: number[], basis: string];
}>();
const selected = ref(-1);
const startingBudget = ref<number | string>('');
const responsible = ref('');
const accountable = ref('');
const choice = computed(() => comparison.value?.options[selected.value]);
const funding = computed(() => {
    const o = choice.value;

    if (
        !o ||
        !comparison.value ||
        o.cost === null ||
        typeof startingBudget.value !== 'number'
    ) {
        return null;
    }

    return {
        option: String.fromCharCode(65 + selected.value),
        name: o.name,
        currency: comparison.value.currency,
        startingBudget: startingBudget.value,
        cost: o.cost,
        extraCapacity: o.extraCapacity,
        responsible: responsible.value,
        accountable: accountable.value,
        staffing: o.staffing,
        risk: o.risk,
        reason: o.reason,
    };
});
function fund() {
    const decision = funding.value;
    const proposal = choice.value?.proposal;

    if (!decision || !proposal) {
        return;
    }

    try {
        const next = approveResourcePlan(props.history, {
            period: proposal.period,
            savings: proposal.savings,
            basis: proposal.verification,
            funding: decision,
        });
        emit('save', next);
        reset();
    } catch (error) {
        message.value =
            error instanceof Error ? error.message : 'Check funding.';
    }
}
const multiple = ref(true);
const dialog = ref<HTMLDialogElement>();
const comparison = ref<ReturnType<typeof compareRecoveries>>();
const prompt = computed(() =>
    (multiple.value ? alternativesPrompt : resourcePrompt)(
        props.project,
        props.history,
    ),
);
const response = ref('');
const message = ref('');
const open = ref(false);
const preview = ref<ReturnType<typeof previewResourceProposal>>();
function reset() {
    dialog.value?.close();
    comparison.value = undefined;
    selected.value = -1;
    responsible.value = '';
    accountable.value = '';
    startingBudget.value = '';
    preview.value = undefined;
    response.value = '';
    message.value = '';
    open.value = false;
}
watch(() => [props.project, props.history], reset, { deep: true });
async function copy() {
    try {
        await navigator.clipboard.writeText(prompt.value);
        message.value = 'Prompt copied.';
    } catch {
        message.value = 'Select and copy the prompt manually.';
    }
}
function review() {
    message.value = '';
    selected.value = -1;

    try {
        if (multiple.value) {
            comparison.value = compareRecoveries(
                response.value,
                props.project,
                props.history,
            );
            nextTick(() => dialog.value?.showModal());

            return;
        }

        preview.value = previewResourceProposal(
            response.value,
            props.project,
            props.history,
        );
    } catch (error) {
        message.value =
            error instanceof Error ? error.message : 'Check the response.';
    }
}
function stage() {
    if (!preview.value) {
        return;
    }

    emit('stage', preview.value.savings, preview.value.verification);
    reset();
}
</script>
<template>
    <div
        class="my-3 space-y-2 rounded-lg border border-teal-700 bg-teal-50 p-3 text-slate-900 [&>button]:mr-2 [&>button]:cursor-pointer [&>button]:rounded-md [&>button]:bg-teal-800 [&>button]:px-3 [&>button]:py-2 [&>button]:text-white [&>textarea]:rounded-md [&>textarea]:border [&>textarea]:bg-white [&>textarea]:p-2"
    >
        <button v-if="!open" @click="open = true">Ask your AI</button>
        <template v-else-if="!preview">
            <strong>External AI · recovery</strong>
            <select
                class="w-full rounded border bg-white p-2"
                aria-label="Request type"
                v-model="multiple"
                @change="
                    response = '';
                    message = '';
                "
            >
                <option :value="true">Compare alternatives</option>
                <option :value="false">Single proposal</option>
            </select>
            <p>
                Review project, task, owner and effort data before sharing.
                Nothing is sent automatically.
            </p>
            <textarea
                readonly
                aria-label="Recovery prompt"
                :value="prompt"
                rows="2"
                class="w-full"
                @focus="($event.target as HTMLTextAreaElement).select()"
            />
            <button @click="copy">Copy recovery prompt</button>
            <a
                class="ml-2 underline"
                href="/agents/OPPM_AGENT_GUIDE.md"
                target="_blank"
                rel="noopener"
                >Agent guide</a
            >
            <textarea
                v-model="response"
                class="mt-2 w-full"
                rows="3"
                aria-label="Agent recovery response"
                placeholder="Paste JSON-compatible YAML"
            />
            <p role="status">{{ message }}</p>
            <button @click="review">
                {{ multiple ? 'Compare options' : 'Preview proposal' }}
            </button>
            <button @click="reset">Cancel</button>
        </template>
        <template v-else>
            <strong
                >AI proposal ·
                {{
                    preview.trial.feasible
                        ? 'Fits capacity'
                        : 'Shortfall remains'
                }}</strong
            >
            <p class="font-bold">
                P{{ preview.before }} → P{{ preview.trial.forecast }} · Due P{{
                    preview.deadline
                }}
                · {{ preview.capacity }} {{ preview.unit }} per period
            </p>
            <div
                v-for="item in preview.actions"
                :key="item.index"
                class="my-2 border-t border-teal-200 pt-1"
            >
                <b
                    >T{{ item.index + 1 }} · {{ item.owner }} ·
                    {{ item.remaining }} →
                    {{ Number((item.remaining - item.saving).toFixed(6)) }}
                    {{ preview.unit }}</b
                >
                <p class="break-words">{{ item.action }}</p>
            </div>
            <p class="break-words">
                <b>Verify</b> · {{ preview.verification }}
            </p>
            <p>
                Estimate only. Review savings and verification before approval.
            </p>
            <button @click="stage">Use in trial</button>
            <button @click="reset">Discard</button>
        </template>
        <dialog
            ref="dialog"
            aria-label="Recovery alternatives"
            class="fixed inset-0 m-auto max-h-[88vh] w-[min(1120px,95vw)] max-w-none overflow-auto rounded-2xl bg-white p-6 text-left text-sm text-slate-800 shadow-xl backdrop:bg-slate-950/35"
            @cancel="comparison = undefined"
        >
            <form
                v-if="choice && comparison"
                class="mx-auto max-w-2xl space-y-4 p-3"
                @submit.prevent="fund"
            >
                <p class="font-semibold text-teal-800">
                    {{ project }} · Decision at P{{ choice.proposal.period }}
                </p>
                <h2 class="text-2xl font-bold">
                    Option {{ String.fromCharCode(65 + selected) }} ·
                    {{ choice.name }}
                </h2>
                <p>
                    {{ choice.staffing }} from P{{
                        choice.proposal.period + 1
                    }}
                    through P{{ history.plan.deadline }}.
                </p>
                <div class="grid grid-cols-2 gap-3 rounded-xl bg-teal-50 p-4">
                    <p>
                        Capacity per period<br /><b
                            >{{ history.plan.capacity }} → {{ choice.capacity }}
                            {{ history.plan.unit }}</b
                        >
                    </p>
                    <p>
                        Forecast<br /><b
                            >P{{ choice.proposal.before }} → P{{
                                choice.result.forecast
                            }}</b
                        >
                    </p>
                </div>
                <p>
                    <b>{{ choice.risk }} risk</b> · {{ choice.reason }}
                </p>
                <p>{{ choice.proposal.verification }}</p>
                <label class="block"
                    >Current resource budget ({{ comparison.currency }})<input
                        v-model.number="startingBudget"
                        aria-label="Current resource budget"
                        class="mt-1 block w-full rounded border p-2"
                        type="number"
                        min="0"
                        max="100000000"
                        step="0.01"
                        required
                /></label>
                <p>
                    Increase by {{ comparison.currency }} {{ choice.cost }}
                    <b v-if="funding"
                        >· Revised budget {{ comparison.currency }}
                        {{ revisedBudget(funding) }}</b
                    >
                </p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        >Responsible<select
                            v-model="responsible"
                            aria-label="Responsible"
                            required
                            class="block w-full rounded border p-2"
                        >
                            <option disabled value="">
                                Choose delivery owner
                            </option>
                            <option
                                v-for="r in roles"
                                :key="r.code"
                                :value="r.code"
                            >
                                {{ r.name }}
                            </option>
                        </select></label
                    >
                    <label
                        >Accountable<select
                            v-model="accountable"
                            aria-label="Accountable"
                            required
                            class="block w-full rounded border p-2"
                        >
                            <option disabled value="">
                                Choose accountable owner
                            </option>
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
                <p>
                    Approval records a local resource decision and locks reports
                    through P{{ choice.proposal.period }}. No payment is made.
                </p>
                <p role="alert">{{ message }}</p>
                <button class="rounded bg-teal-800 px-4 py-2 text-white">
                    Approve funded recovery
                </button>
                <button
                    type="button"
                    class="ml-3 rounded border px-4 py-2"
                    @click="selected = -1"
                >
                    Back to comparison
                </button>
            </form>
            <template v-else-if="comparison">
                <button
                    class="float-right rounded border px-3 py-2"
                    @click="
                        dialog?.close();
                        comparison = undefined;
                    "
                >
                    Back to reply
                </button>
                <p class="font-semibold text-teal-800">
                    {{ project }} · Report P{{
                        comparison.options[0].proposal.period
                    }}
                </p>
                <h2 class="my-2 text-2xl font-bold">Recovery alternatives</h2>
                <p>
                    Due P{{ history.plan.deadline }} · Current forecast P{{
                        comparison.options[0].proposal.before
                    }}
                    · Costs and risks are estimates. Studio calculates the
                    schedule.
                </p>
                <div class="my-4 overflow-x-auto">
                    <table
                        class="w-full table-fixed text-left [overflow-wrap:anywhere] [&_td]:border-t [&_td]:border-slate-200 [&_td]:p-3 [&_td]:align-top [&_th]:p-3"
                        :style="{
                            minWidth:
                                140 + comparison.options.length * 235 + 'px',
                        }"
                    >
                        <thead class="bg-slate-900 text-white">
                            <tr>
                                <th class="w-36">Option</th>
                                <th
                                    v-for="(o, i) in comparison.options"
                                    :key="o.name"
                                >
                                    {{ String.fromCharCode(65 + i) }} ·
                                    {{ o.name }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th>Added cost</th>
                                <td
                                    v-for="o in comparison.options"
                                    :key="o.name"
                                    class="font-bold"
                                >
                                    {{
                                        o.cost === null
                                            ? 'Unknown'
                                            : comparison.currency +
                                              ' ' +
                                              o.cost.toLocaleString('en-US', {
                                                  maximumFractionDigits: 6,
                                              })
                                    }}
                                </td>
                            </tr>
                            <tr>
                                <th>Staffing</th>
                                <td
                                    v-for="o in comparison.options"
                                    :key="o.name"
                                >
                                    {{ o.staffing }}<br /><b
                                        >{{ o.capacity }}
                                        {{ history.plan.unit }} / period</b
                                    >
                                </td>
                            </tr>
                            <tr class="bg-slate-50">
                                <th>Schedule</th>
                                <td
                                    v-for="o in comparison.options"
                                    :key="o.name"
                                    :class="
                                        o.result.missed.length
                                            ? 'text-amber-900'
                                            : 'text-teal-800'
                                    "
                                >
                                    <b
                                        >P{{ o.result.forecast }} ·
                                        {{
                                            o.result.missed.length
                                                ? 'Late'
                                                : 'On time'
                                        }}</b
                                    ><br />{{
                                        o.result.over
                                            ? o.result.over +
                                              ' ' +
                                              history.plan.unit +
                                              ' over effort budget'
                                            : 'Within effort budget'
                                    }}
                                </td>
                            </tr>
                            <tr>
                                <th>Risk</th>
                                <td
                                    v-for="o in comparison.options"
                                    :key="o.name"
                                >
                                    <b>{{ o.risk }}</b> · {{ o.reason }}
                                </td>
                            </tr>
                            <tr>
                                <th>Effort saved</th>
                                <td
                                    v-for="o in comparison.options"
                                    :key="o.name"
                                >
                                    {{
                                        o.proposal.actions
                                            .filter((a) => a.saving)
                                            .map(
                                                (a) =>
                                                    'T' +
                                                    (a.index + 1) +
                                                    ' · ' +
                                                    a.saving +
                                                    ' ' +
                                                    history.plan.unit,
                                            )
                                            .join(', ') || 'None'
                                    }}
                                </td>
                            </tr>
                            <tr>
                                <th>Verify</th>
                                <td
                                    v-for="o in comparison.options"
                                    :key="o.name"
                                >
                                    {{ o.proposal.verification }}
                                </td>
                            </tr>
                            <tr>
                                <th>Trial</th>
                                <td
                                    v-for="(o, i) in comparison.options"
                                    :key="o.name"
                                >
                                    <button
                                        v-if="o.eligible"
                                        class="rounded bg-teal-800 px-4 py-2 text-white"
                                        @click="
                                            preview = o.proposal;
                                            dialog?.close();
                                            comparison = undefined;
                                        "
                                    >
                                        Review option
                                        {{
                                            String.fromCharCode(65 + i)
                                        }}</button
                                    ><button
                                        v-else-if="
                                            o.cost !== null &&
                                            o.result.feasible &&
                                            o.proposal.period <
                                                history.plan.deadline
                                        "
                                        class="rounded border border-teal-800 px-4 py-2 text-teal-900"
                                        @click="selected = i"
                                    >
                                        Review funding
                                        {{
                                            String.fromCharCode(65 + i)
                                        }}</button
                                    ><span v-else>{{
                                        o.cost !== 0 || o.extraCapacity
                                            ? 'Review cost or staffing first'
                                            : 'Shortfall remains'
                                    }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p>
                    Review changes to cost or staffing separately before
                    approving a funded recovery.
                </p>
            </template>
        </dialog>
    </div>
</template>
