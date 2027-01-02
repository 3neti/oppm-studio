<script setup lang="ts">
import { computed, ref } from 'vue';
import { activityTitle, planActivity } from '@/composables/leadTasks';
import type { DailyLead, SetupTask } from '@/composables/leadTasks';
const props = defineProps<{
    leads: DailyLead[];
    leader: string;
    days: number;
    results: string[];
}>();
const tasks = defineModel<SetupTask[]>('tasks', { required: true });
const people = defineModel<string[]>('people', { required: true });
const owners = ref<Record<string, string>>(Object.create(null));
const supports = ref<Record<string, number>>(Object.create(null));
const error = ref('');
const suggestions = computed(() =>
    props.leads.map((lead) => ({
        lead,
        row: tasks.value.find(
            (t) => t.lead === lead.label.trim().toLowerCase(),
        ),
    })),
);
function add(lead: DailyLead) {
    error.value = planActivity(
        tasks.value,
        people.value,
        props.leader,
        lead,
        props.days,
        owners.value[lead.label] ?? '',
        supports.value[lead.label] ?? 0,
    );
}
</script>
<template>
    <div class="grid gap-3">
        <p>
            {{ leader || 'The project lead' }} stays accountable.
            <span v-if="suggestions.some((item) => !item.row)"
                >Enter a name or leave the owner blank to assign the lead.</span
            >
        </p>
        <datalist id="activity-team">
            <option
                v-for="name in [leader, ...people]"
                :key="name"
                :value="name"
            />
        </datalist>
        <section
            v-for="{ lead, row } in suggestions"
            :key="lead.label"
            class="rounded-xl border border-teal-900/15 bg-white p-3"
        >
            <strong class="block">{{
                row?.title ?? activityTitle(lead)
            }}</strong>
            <template v-if="row">
                <p class="mt-1 text-teal-800">
                    ✓ On the plan · Days {{ row.start }}–{{ row.end }}
                </p>
                <p>
                    Responsible ·
                    {{ [leader || 'Project lead', ...people][row.owner] }}
                </p>
                <p>Supports · {{ results[row.result] }}</p>
            </template>
            <template v-else>
                <p class="mt-1 text-teal-800">
                    Days 1–{{ days }} · {{ lead.daily * days }} total
                </p>
                <label v-if="results.length > 1"
                    >Supports<select v-model="supports[lead.label]">
                        <option :value="undefined">{{ results[0] }}</option>
                        <option
                            v-for="(name, i) in results.slice(1)"
                            :key="i"
                            :value="i + 1"
                        >
                            {{ name }}
                        </option>
                    </select></label
                >
                <div class="mt-2 flex items-end gap-2">
                    <label class="min-w-0 grow"
                        >Responsible<input
                            v-model="owners[lead.label]"
                            list="activity-team"
                            :placeholder="leader || 'Project lead'"
                            maxlength="24"
                    /></label>
                    <button
                        type="button"
                        :aria-label="'Add ' + lead.label + ' task'"
                        @click="add(lead)"
                    >
                        + Add
                    </button>
                </div>
            </template>
        </section>
        <p v-if="error" role="alert">{{ error }}</p>
        <p class="text-xs">
            Open squares show planned work. Edit dates in Schedule and
            assignments in People.
        </p>
    </div>
</template>
<style scoped>
label {
    display: block;
    font-size: 12px;
    margin-top: 4px;
}
input,
select {
    display: block;
    background: white;
    border: 1px solid #8aada3;
    border-radius: 6px;
    padding: 7px;
    width: 100%;
    font-size: 14px;
}
button {
    cursor: pointer;
    color: white;
    background: #006750;
    border-radius: 6px;
    padding: 8px 12px;
    white-space: nowrap;
}
</style>
