<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X, Check, SlidersHorizontal } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';
import RoleAssignments from '@/components/RoleAssignments.vue';
import type { GridData } from '@/composables/useGridInspection';
import { updateRisk, addRisk, removeRisk } from '@/routes/studio';

const props = defineProps<
    Pick<GridData, 'roles' | 'groups'> & {
        risk: GridData['risks'][number];
        index: number;
        days: number;
        creating?: boolean;
        editing?: boolean;
    }
>();
const emit = defineEmits<{ close: [] }>();
const risk = props.risk;
const confirming = ref(false);
const heading = ref<HTMLHeadingElement>();
const form = useForm({
    risk: props.index + 1,
    title: risk.title,
    status: risk.status,
    review_day: risk.review_day,
    manual_forecast: risk.manual_forecast,
    target_or_threshold: risk.target_or_threshold,
    summary: risk.summary ?? undefined,
    objective_impact: Object.fromEntries(
        props.groups.map(({ id }) => [id, risk.objective_impact[id] ?? '']),
    ),
    raci: Object.fromEntries(
        props.roles.map(({ code }) => [code, risk.raci[code] ?? '']),
    ),
});
const statuses = [
    {
        value: 'resolved',
        label: 'Resolved',
        color: 'bg-green-50 text-green-800 border-green-300',
    },
    {
        value: 'pending',
        label: 'Pending',
        color: 'bg-amber-50 text-amber-900 border-amber-300',
    },
    {
        value: 'immediate',
        label: 'Immediate attention',
        color: 'bg-red-50 text-red-800 border-red-300',
    },
];
function canClose() {
    return (
        !form.processing &&
        (!form.isDirty || window.confirm('Discard unsaved risk edits?'))
    );
}
function close() {
    if (canClose()) {
        emit('close');
    }
}
function remove() {
    if (props.creating || form.processing || !confirming.value) {
        return;
    }

    form.transform(() => ({ risk: props.index + 1, id: risk.id })).delete(
        removeRisk.url(),
        { preserveScroll: true, onSuccess: () => emit('close') },
    );
}
function save() {
    if (confirming.value || !form.isDirty || form.processing) {
        return;
    }

    form.submit(props.creating ? addRisk() : updateRisk(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
function beforeLeave(event: BeforeUnloadEvent) {
    if (form.isDirty) {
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
        aria-label="Risk inspector"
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
                {{ creating ? 'New risk' : 'Risk inspector' }}
            </h2>
            <span
                class="rounded-md bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-800"
                >Risk {{ risk.id }}</span
            >
            <button
                aria-label="Close risk inspector"
                class="ml-auto rounded-md p-1.5 hover:bg-slate-100"
                @click="close"
            >
                <X :size="17" />
            </button>
        </header>
        <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
            <div class="min-h-0 flex-1 space-y-2.5 overflow-y-auto px-5 py-3">
                <label class="block font-semibold"
                    >Risk name<input
                        class="field mt-1"
                        required
                        maxlength="65"
                        :disabled="!editing && !creating"
                        v-model="form.title"
                /></label>
                <fieldset :disabled="editing && !creating">
                    <legend>Status</legend>
                    <div class="mt-1 flex gap-1 text-xs">
                        <label
                            v-for="item in statuses"
                            :key="item.value"
                            :class="
                                item.value === form.status
                                    ? item.color
                                    : 'border-slate-200 text-slate-600'
                            "
                            class="flex flex-auto cursor-pointer items-center justify-center gap-1 rounded-md border py-2 font-medium has-focus-visible:outline-2"
                        >
                            <input
                                class="sr-only"
                                type="radio"
                                v-model="form.status"
                                :value="item.value"
                                name="status"
                            />
                            <Check
                                v-if="item.value === form.status"
                                :size="13"
                            />{{ item.label }}</label
                        >
                    </div>
                </fieldset>
                <label class="block font-semibold"
                    >Threshold or action<textarea
                        class="field mt-1 block"
                        rows="2"
                        required
                        maxlength="110"
                        :disabled="!editing && !creating"
                        v-model="form.target_or_threshold"
                    />
                </label>
                <label
                    class="flex items-center justify-between gap-3 font-semibold"
                    >Review deadline
                    <select
                        v-model="form.review_day"
                        :disabled="!editing && !creating"
                        class="rounded-md border border-slate-200 bg-white px-2 py-1.5 text-xs disabled:bg-slate-100"
                    >
                        <option :value="null">Unassigned</option>
                        <option v-for="day in days" :key="day" :value="day">
                            Day {{ day }}
                        </option>
                    </select></label
                >
                <fieldset :disabled="!editing && !creating">
                    <legend>Objective impact</legend>
                    <div
                        class="mt-1 grid grid-cols-2 gap-1.5 min-[380px]:grid-cols-3"
                    >
                        <label
                            v-for="group in groups"
                            :key="group.id"
                            :title="group.target"
                            class="grid gap-0.5 rounded-md border border-slate-200 p-1.5 text-[11px]"
                        >
                            <span>{{ group.id }} {{ group.short_label }}</span>
                            <select
                                class="cursor-pointer font-semibold"
                                :class="
                                    form.objective_impact[group.id]
                                        ? 'text-teal-800'
                                        : 'text-slate-500'
                                "
                                :aria-label="group.id + ' impact'"
                                v-model="form.objective_impact[group.id]"
                            >
                                <option value="">– None</option>
                                <option value="direct">● Direct</option>
                                <option value="indirect">○ Indirect</option>
                            </select></label
                        >
                    </div>
                </fieldset>
                <div
                    v-if="risk.summary !== null"
                    class="space-y-2 rounded-lg bg-slate-50 p-3"
                >
                    <label class="flex items-center gap-2 font-semibold"
                        ><input
                            type="checkbox"
                            class="accent-teal-700"
                            v-model="form.manual_forecast"
                        />Use written note in forecast</label
                    >
                    <p class="text-xs text-slate-600">
                        {{
                            form.manual_forecast
                                ? 'The written note replaces live commentary.'
                                : 'Live commentary follows status, deadline, action and RACI. The written note is saved separately.'
                        }}
                    </p>
                    <label
                        v-if="form.manual_forecast || creating"
                        class="block font-semibold"
                        >Written note<textarea
                            class="field mt-1 block text-xs"
                            required
                            maxlength="160"
                            rows="3"
                            v-model="form.summary"
                        />
                    </label>
                </div>
                <fieldset :disabled="!editing && !creating">
                    <RoleAssignments v-model="form.raci" :roles="roles" />
                </fieldset>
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
                <div
                    v-if="confirming"
                    class="rounded-lg border border-red-200 bg-red-50 p-3"
                    role="alert"
                >
                    <p class="font-semibold text-red-900">
                        Remove Risk {{ risk.id }} · {{ risk.title }}?
                    </p>
                    <p class="my-2 text-xs text-red-900">
                        This removes its objective links, assignments{{
                            risk.summary !== null ? ' and forecast note' : ''
                        }}. Undo restores the saved risk.
                    </p>
                    <div class="flex items-center justify-between">
                        <button
                            type="button"
                            :disabled="form.processing"
                            @click="confirming = false"
                        >
                            Keep risk</button
                        ><button
                            type="button"
                            :disabled="form.processing"
                            @click="remove"
                            class="rounded-md bg-red-700 px-3 py-2 font-semibold text-white"
                        >
                            Confirm removal
                        </button>
                    </div>
                </div>
                <div v-else class="flex items-center justify-between">
                    <button
                        v-if="editing && !creating"
                        type="button"
                        class="text-red-700 disabled:opacity-40"
                        :disabled="form.processing || form.isDirty"
                        :title="
                            form.isDirty
                                ? 'Save or cancel your edits first.'
                                : 'Remove this risk from the draft.'
                        "
                        @click="confirming = true"
                    >
                        Remove risk
                    </button>
                    <button
                        type="button"
                        @click="close"
                        class="px-2 py-2 font-medium text-slate-600"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing || !form.isDirty"
                        class="flex items-center gap-2 rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white disabled:opacity-50"
                    >
                        <Check :size="15" />{{
                            form.processing
                                ? 'Saving…'
                                : creating
                                  ? 'Add risk'
                                  : 'Apply changes'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </aside>
</template>
<style scoped>
legend {
    font-weight: 600;
}
.field {
    border: 1px solid #dce3ea;
    border-radius: 7px;
    padding: 6px 10px;
    width: 100%;
    font-weight: 400;
}
.period {
    display: flex;
    align-items: center;
    justify-content: space-between;
    color: #53657a;
    font-size: 12px;
}
.period input {
    width: 56px;
    text-align: right;
    font-weight: 600;
    color: #17293a;
}
button,
select {
    cursor: pointer;
}
button:disabled {
    cursor: default;
}
textarea:focus-visible,
input:focus-visible,
select:focus-visible {
    outline: 2px solid #0d9488;
}
</style>
