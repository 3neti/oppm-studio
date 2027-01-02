<script setup lang="ts">
import { computed, ref } from 'vue';
import type { SetupRisk } from '@/composables/leadRisks';

const props = defineProps<{
    suggestion: SetupRisk;
    names: string[];
    results: string[];
    days: number;
}>();
const risks = defineModel<SetupRisk[]>({ required: true });
const proposed = ref({ ...props.suggestion });
const accepted = computed(() =>
    risks.value.find((r) => r.source === props.suggestion.source),
);
const row = computed(() => accepted.value ?? proposed.value);
const valid = computed(
    () =>
        row.value.title.trim() &&
        row.value.response.trim() &&
        Number.isInteger(row.value.day) &&
        row.value.day >= 1 &&
        row.value.day <= props.days,
);
function add() {
    if (valid.value && !accepted.value && risks.value.length < 6) {
        risks.value.push({ ...proposed.value });
    }
}
function remove() {
    if (accepted.value) {
        proposed.value = { ...accepted.value };
        risks.value = risks.value.filter((r) => r !== accepted.value);
    }
}
</script>
<template>
    <div class="grid gap-2">
        <label>Risk<input v-model="row.title" maxlength="65" /></label>
        <label
            >Mitigation<textarea
                v-model="row.response"
                maxlength="110"
                rows="3"
            />
        </label>
        <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-2">
            <label
                >Responsible<select v-model="row.owner">
                    <option v-for="(name, i) in names" :key="i" :value="i">
                        {{ name }}
                    </option>
                </select></label
            >
            <label
                >Review day<input
                    type="number"
                    v-model.number="row.day"
                    min="1"
                    :max="days"
            /></label>
        </div>
        <label
            >Affected objective<select v-model="row.result">
                <option v-for="(name, i) in results" :key="i" :value="i">
                    {{ name }}
                </option>
            </select></label
        >
        <p class="text-xs">
            {{ names[0] }} remains accountable. Review dates count from Day 1.
        </p>
        <div
            v-if="accepted"
            class="flex items-center justify-between rounded-lg bg-teal-50 px-2"
        >
            <strong role="status">✓ Added · Pending</strong>
            <button type="button" @click="remove">Remove</button>
        </div>
        <p v-else-if="risks.length >= 6">All six risk rows are in use.</p>
        <button v-else type="button" :disabled="!valid" @click="add">
            Add risk to plan
        </button>
    </div>
</template>
<style scoped>
label {
    font-weight: 600;
    font-size: 13px;
    min-width: 0;
}
input,
textarea,
select {
    display: block;
    width: 100%;
    border: 1px solid #8aada3;
    background: white;
    border-radius: 6px;
    padding: 6px;
    font:
        400 14px/1.35 'Open Sans',
        sans-serif;
    margin-top: 3px;
}
button {
    background: #d4f3e7;
    color: #103e36;
    cursor: pointer;
    border-radius: 8px;
    padding: 8px;
    font-weight: 600;
}
button:disabled {
    opacity: 0.5;
    cursor: default;
}
</style>
