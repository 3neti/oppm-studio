<script setup lang="ts">
import { nextTick, ref } from 'vue';
import StudioSetupEditor from '@/components/StudioSetupEditor.vue';

export type SetupRisk = {
    id: string;
    title: string;
    target_or_threshold: string;
    status: 'pending' | 'immediate' | 'resolved';
    review_day?: number;
    objective_impact: Record<string, 'direct' | 'indirect'>;
    raci: Record<string, string>;
};
const props = defineProps<{
    risks: SetupRisk[];
    days: number;
    capacity: number;
    firstRole: string;
}>();
const editing = defineModel<boolean>('editing', { required: true });
const emit = defineEmits<{
    save: [index: number, risk: SetupRisk];
    remove: [index: number];
}>();
const draft = ref<SetupRisk>();
const row = ref(0);
const first = ref<HTMLInputElement>();
async function open(index: number) {
    row.value = index;
    const existing = props.risks[index];
    const id = Array.from({ length: props.capacity }, (_, i) =>
        String.fromCharCode(65 + i),
    ).find((id) => !props.risks.some((risk) => risk.id === id));

    if (!existing && !id) {
        return;
    }

    draft.value = existing
        ? { ...existing }
        : {
              id: id!,
              title: '',
              target_or_threshold: '',
              status: 'pending',
              objective_impact: {},
              raci: { [props.firstRole]: 'A/R' },
          };
    editing.value = true;
    await nextTick();
    first.value?.form?.scrollIntoView({ block: 'nearest' });
    first.value?.focus({ preventScroll: true });
}
function close() {
    draft.value = undefined;
    editing.value = false;
}
function save() {
    if (!draft.value) {
        return;
    }

    const risk = {
        ...draft.value,
        title: draft.value.title.trim(),
        target_or_threshold: draft.value.target_or_threshold.trim(),
    };

    if (!risk.review_day) {
        delete risk.review_day;
    }

    emit('save', row.value, risk);
    close();
}
</script>
<template>
    <g>
        <g
            v-for="(risk, i) in risks"
            :key="risk.id"
            role="button"
            tabindex="0"
            class="cursor-text fill-transparent hover:fill-teal-500/15 focus:fill-teal-500/15"
            :aria-label="'Edit risk ' + risk.id"
            @click="open(i)"
            @keydown.enter.prevent="open(i)"
            @keydown.space.prevent="open(i)"
        >
            <title>Edit risk {{ risk.id }} · {{ risk.title }}</title>
            <rect x="93" :y="322.125 + 9.75 * i" width="527.25" height="9.75" />
        </g>
        <g
            v-if="risks.length < capacity"
            role="button"
            aria-label="Add risk"
            tabindex="0"
            class="cursor-pointer fill-teal-50 hover:fill-teal-100 focus:fill-teal-100"
            :transform="
                'translate(108 ' + (322.125 + 9.75 * risks.length) + ')'
            "
            @click="open(risks.length)"
            @keydown.enter.prevent="open(risks.length)"
            @keydown.space.prevent="open(risks.length)"
        >
            <rect
                width="242"
                height="9.5"
                stroke="#0f766e"
                stroke-width=".55"
                stroke-dasharray="3 2"
            />
            <text x="5" y="7.5" font-weight="600" font-size="7.5" fill="#115e59"
                >+ Add risk</text
            >
        </g>
        <g v-if="draft">
            <rect
                x="31"
                y="41"
                width="690"
                height="533"
                fill="transparent"
                @click="close"
            />
            <StudioSetupEditor
                x="184"
                :y="122 + row * 9.75"
                width="320"
                height="199"
            >
                <form
                    class="rounded-md border border-teal-700 bg-white p-3 text-[9px] leading-tight whitespace-normal text-slate-800"
                    @submit.prevent="save"
                    @keydown.esc.prevent.stop="close"
                >
                    <strong class="mb-2 block text-[11px] text-teal-900"
                        >{{ risks[row] ? 'Edit' : 'Add' }} risk
                        {{ draft.id }}</strong
                    >
                    <label
                        >Risk description<input
                            ref="first"
                            v-model="draft.title"
                            required
                            maxlength="65"
                            pattern=".*\S.*"
                    /></label>
                    <label
                        >Target or threshold<input
                            v-model="draft.target_or_threshold"
                            required
                            maxlength="110"
                            pattern=".*\S.*"
                    /></label>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            >Status<select v-model="draft.status">
                                <option value="pending">Pending</option>
                                <option value="immediate">
                                    Immediate attention
                                </option>
                                <option value="resolved">Resolved</option>
                            </select></label
                        >
                        <label
                            >Review day (optional)<input
                                v-model.number="draft.review_day"
                                type="number"
                                min="1"
                                :max="days"
                        /></label>
                    </div>
                    <p>
                        Use the left cells for impacts and the right cells for
                        RACI.
                    </p>
                    <div class="mt-2 flex items-center justify-end gap-3">
                        <button
                            v-if="risks[row]"
                            type="button"
                            class="mr-auto text-red-700"
                            @click="
                                emit('remove', row);
                                close();
                            "
                        >
                            Remove risk
                        </button>
                        <button type="button" @click="close">Cancel</button>
                        <button
                            type="submit"
                            class="rounded bg-teal-800 px-3 py-1 font-semibold text-white"
                        >
                            Save risk
                        </button>
                    </div>
                </form>
            </StudioSetupEditor>
        </g>
    </g>
</template>
<style scoped>
@reference "../../css/app.css";
input,
select {
    @apply mt-0.5 mb-1.5 block w-full rounded border border-slate-300 px-1 py-0.5 text-[10px] focus:outline-teal-700;
}
</style>
