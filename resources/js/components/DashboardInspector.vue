<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { onMounted, onUnmounted, ref, computed, watch, nextTick } from 'vue';

import type { GridData } from '@/composables/useGridInspection';
import { updateDashboard } from '@/routes/studio';

const props = defineProps<{
    measures: (GridData['dashboard'][number] & { hidden: boolean })[];
    dashboard: GridData['dashboard'];
    capacity: number;
    linkedFunding: boolean;
    editing: boolean;
    selectedLabel?: string;
}>();
const emit = defineEmits<{ close: [] }>();
const heading = ref<HTMLHeadingElement>();
const form = useForm({
    measures: props.measures.map((row) => ({ ...row })),
});
const orderedMeasures = computed(() => {
    const order = new Map(
        props.dashboard.map((item, index) => [item.label, index]),
    );

    return form.measures
        .map((row, i) => ({
            row,
            i,
            position: order.get(row.label) ?? order.size,
        }))
        .sort((a, b) => a.position - b.position);
});
const removing = ref<number>();
const visible = computed(
    () => form.measures.filter((row) => !row.hidden).length,
);
const added = ref<number[]>([]);
const newLabel = ref<HTMLInputElement>();
function captureLabel(el: unknown) {
    if (el instanceof HTMLInputElement) {
        newLabel.value = el;
    }
}
function addMetric() {
    if (visible.value >= props.capacity) {
        return;
    }

    added.value.push(form.measures.length);
    form.measures.push({
        label: '',
        currency: false,
        current: 0,
        target: 1,
        hidden: false,
    });
    nextTick(() => newLabel.value?.focus());
}
function removeMetric(index: number) {
    if (visible.value <= 1) {
        return;
    }

    if (props.linkedFunding && index < 2) {
        form.measures[index].hidden = true;
    } else {
        form.measures.splice(index, 1);
        added.value = added.value
            .filter((i) => i !== index)
            .map((i) => (i > index ? i - 1 : i));
    }

    removing.value = undefined;
}
const receipt = ref<number | ''>('');
const funding = computed(() => form.measures[1]);
const money = (amount: number) => '$' + amount.toLocaleString('en-US');
const percent = (amount: number, target: number) =>
    target > 0
        ? ((amount * 100) / target).toLocaleString('en-US', {
              maximumFractionDigits: 1,
          }) + '%'
        : '—';
const remaining = computed(() =>
    Math.max(0, funding.value.target - funding.value.current),
);
const invalid = computed(
    () =>
        props.linkedFunding && funding.value.current < form.measures[0].current,
);
watch(
    () => form.measures[0].current,
    (value, old) => {
        if (!props.linkedFunding) {
            return;
        }

        funding.value.current =
            Number(funding.value.current) + Number(value) - Number(old);
    },
);
function addReceipt() {
    if (receipt.value && Number.isInteger(receipt.value) && receipt.value > 0) {
        funding.value.current = Number(funding.value.current) + receipt.value;
        receipt.value = '';
    }
}
function canClose() {
    return (
        !form.processing &&
        ((!form.isDirty && !receipt.value) ||
            window.confirm('Discard unsaved dashboard edits?'))
    );
}
function close() {
    if (canClose()) {
        emit('close');
    }
}
function save() {
    if (
        removing.value !== undefined ||
        !form.isDirty ||
        form.processing ||
        invalid.value ||
        receipt.value
    ) {
        return;
    }

    form.patch(updateDashboard.url(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
function beforeLeave(event: BeforeUnloadEvent) {
    if (form.isDirty || receipt.value) {
        event.preventDefault();
    }
}
onMounted(() => {
    heading.value?.focus({ preventScroll: true });
    window.addEventListener('beforeunload', beforeLeave);
});
onUnmounted(() => window.removeEventListener('beforeunload', beforeLeave));
defineExpose({ canClose, close });
</script>
<template>
    <aside
        aria-label="Dashboard inspector"
        class="absolute inset-0 z-20 flex flex-col border-l border-slate-200 bg-white text-[13px] text-slate-800 shadow-lg md:static md:w-[390px] md:shrink-0"
    >
        <header
            class="flex items-center gap-2.5 border-b border-slate-200 px-5 py-3.5"
        >
            <SlidersHorizontal :size="16" class="text-teal-800" />
            <h2
                ref="heading"
                tabindex="-1"
                class="text-base font-semibold outline-none"
            >
                Dashboard inspector
            </h2>
            <button
                aria-label="Close dashboard inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
                <div
                    v-if="linkedFunding"
                    class="rounded-xl bg-teal-900 p-4 text-white"
                    aria-live="polite"
                >
                    <div
                        class="flex items-center justify-between text-xs text-teal-100"
                    >
                        Budget funded
                        <span>{{
                            percent(funding.current, funding.target)
                        }}</span>
                    </div>
                    <div class="my-1 text-2xl font-semibold">
                        {{ money(Number(funding.current)) }}
                        <span class="text-sm font-normal text-teal-100"
                            >of {{ money(Number(funding.target)) }}</span
                        >
                    </div>
                    <div class="text-xs">
                        {{
                            remaining
                                ? money(remaining) + ' remaining'
                                : 'Budget fully funded'
                        }}
                    </div>
                </div>
                <div v-if="linkedFunding && !editing">
                    <label for="receipt" class="font-semibold"
                        >Additional receipt (USD)</label
                    >
                    <div class="mt-1 flex gap-2">
                        <input
                            id="receipt"
                            v-model.number="receipt"
                            type="number"
                            min="1"
                            step="1"
                            placeholder="Amount"
                            @keydown.enter.prevent="addReceipt"
                        />
                        <button
                            type="button"
                            class="shrink-0 rounded-md border border-teal-700 px-3 font-semibold text-teal-800 disabled:opacity-50"
                            :disabled="
                                !receipt ||
                                receipt < 1 ||
                                !Number.isInteger(receipt)
                            "
                            @click="addReceipt"
                        >
                            Add to total
                        </button>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-500">
                        Startup cash is already included in total received.
                    </p>
                </div>
                <div class="flex gap-4 text-xs text-slate-600">
                    <span class="font-semibold"
                        >Metrics {{ visible }}/{{ capacity }}</span
                    ><button
                        v-if="editing"
                        type="button"
                        class="font-semibold text-teal-800 disabled:text-slate-400"
                        :disabled="
                            visible >= capacity ||
                            removing !== undefined ||
                            form.processing
                        "
                        @click="addMetric"
                    >
                        + Add metric</button
                    ><span class="ml-auto"
                        ><i class="bg-green-400"></i> Current</span
                    ><span><i class="bg-green-700"></i> Target</span>
                </div>
                <div class="space-y-2">
                    <fieldset
                        v-for="{ row, i } in orderedMeasures"
                        :key="i"
                        class="rounded-lg border p-3"
                        :class="
                            row.label === selectedLabel
                                ? 'border-teal-500 bg-teal-50/60'
                                : 'border-slate-200'
                        "
                    >
                        <div v-if="added.includes(i)" class="mb-2 flex gap-2">
                            <input
                                :ref="captureLabel"
                                aria-label="Metric name"
                                required
                                maxlength="18"
                                placeholder="Metric name"
                                v-model="row.label"
                            />
                            <select
                                aria-label="Metric unit"
                                class="rounded-md border border-slate-300 px-2"
                                v-model="row.currency"
                            >
                                <option :value="false">Count</option>
                                <option :value="true">
                                    {{ row.currency_code ?? 'USD' }}
                                </option>
                            </select>
                        </div>
                        <div class="flex justify-between font-semibold">
                            {{ row.label || 'New metric'
                            }}<span class="text-teal-800">{{
                                percent(row.current, row.target)
                            }}</span>
                        </div>
                        <div
                            class="my-2 overflow-hidden rounded-sm bg-slate-100"
                        >
                            <div
                                v-for="field in ['current', 'target'] as const"
                                :key="field"
                                class="h-1"
                                :class="
                                    field === 'current'
                                        ? 'bg-green-400'
                                        : 'bg-green-700'
                                "
                                :style="{
                                    width:
                                        (100 * row[field]) /
                                            Math.max(
                                                row.current,
                                                row.target,
                                                1,
                                            ) +
                                        '%',
                                }"
                            ></div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label
                                v-for="field in ['current', 'target'] as const"
                                :key="field"
                                class="flex items-center gap-1 text-xs whitespace-nowrap text-slate-600 capitalize"
                                >{{ field }}
                                {{
                                    row.currency
                                        ? (row.currency_code ?? '$')
                                        : ''
                                }}
                                <input
                                    type="number"
                                    required
                                    :aria-label="row.label + ' ' + field"
                                    :min="field === 'current' ? 0 : 1"
                                    max="999999999"
                                    step="1"
                                    :disabled="
                                        editing
                                            ? field === 'current' &&
                                              !added.includes(i)
                                            : field === 'target'
                                    "
                                    class="disabled:bg-slate-100 disabled:text-slate-500"
                                    v-model.number="row[field]"
                            /></label>
                        </div>
                        <div v-if="editing" class="mt-2 text-xs">
                            <div
                                v-if="removing === i"
                                class="space-y-2 rounded-md bg-red-50 p-2"
                            >
                                <p>
                                    Remove {{ row.label || 'this metric' }} from
                                    the dashboard?
                                    {{
                                        linkedFunding && i < 2
                                            ? 'Funding figures will remain available for the forecast.'
                                            : 'Its values will be removed when you apply changes.'
                                    }}
                                </p>
                                <div class="flex justify-between">
                                    <button
                                        type="button"
                                        @click="removing = undefined"
                                    >
                                        Keep metric</button
                                    ><button
                                        type="button"
                                        class="font-semibold text-red-800"
                                        @click="removeMetric(i)"
                                    >
                                        Confirm removal
                                    </button>
                                </div>
                            </div>
                            <div
                                v-else-if="row.hidden"
                                class="flex justify-between text-slate-500"
                            >
                                Forecast only<button
                                    type="button"
                                    class="font-semibold text-teal-800"
                                    :disabled="
                                        visible >= capacity ||
                                        removing !== undefined
                                    "
                                    @click="row.hidden = false"
                                >
                                    Restore metric
                                </button>
                            </div>
                            <button
                                v-else
                                type="button"
                                :aria-label="'Remove ' + row.label"
                                class="font-medium text-red-700 disabled:opacity-40"
                                :disabled="
                                    visible <= 1 ||
                                    removing !== undefined ||
                                    form.processing
                                "
                                @click="removing = i"
                            >
                                Remove metric
                            </button>
                        </div>
                    </fieldset>
                </div>
                <p v-if="invalid" role="alert" class="text-red-700">
                    Total received must include startup cash.
                </p>
                <p v-if="linkedFunding" class="text-xs text-slate-500">
                    The funding forecast updates automatically. Review task and
                    risk wording if amounts or targets change.
                </p>
            </div>
            <div class="border-t border-slate-200 px-5 py-3">
                <p
                    v-for="error in form.errors"
                    :key="error"
                    role="alert"
                    class="mb-1 text-red-700"
                >
                    {{ error }}
                </p>
                <div class="flex items-center justify-between">
                    <button
                        type="button"
                        @click="close"
                        class="px-2 py-2 font-medium text-slate-600"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="
                            form.processing ||
                            removing !== undefined ||
                            !form.isDirty ||
                            invalid ||
                            !!receipt
                        "
                        class="flex items-center gap-2 rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white disabled:opacity-50"
                    >
                        <Check :size="15" />{{
                            form.processing ? 'Saving…' : 'Apply changes'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </aside>
</template>
<style scoped>
input {
    border: 1px solid #dce3ea;
    border-radius: 6px;
    background: white;
    padding: 6px;
    min-width: 0;
    width: 100%;
    color: #17293a;
    font-variant-numeric: tabular-nums;
}
input:focus-visible {
    outline: 2px solid #0d9488;
}
i {
    display: inline-block;
    width: 9px;
    height: 9px;
    margin-right: 4px;
    border-radius: 2px;
}
button:enabled {
    cursor: pointer;
}
</style>
