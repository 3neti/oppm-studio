<script setup lang="ts">
import { computed } from 'vue';
import { assignments, options, assignmentWarnings } from '@/composables/raci';
import type { GridData } from '@/composables/useGridInspection';

defineProps<Pick<GridData, 'roles'>>();
const assignmentsByRole = defineModel<Record<string, string>>({
    required: true,
});
const warnings = computed(() => assignmentWarnings(assignmentsByRole.value));
</script>
<template>
    <fieldset>
        <legend class="font-semibold">Responsibilities</legend>
        <div class="mt-1.5 divide-y divide-slate-100">
            <label
                v-for="role in roles"
                :key="role.code"
                class="flex items-center gap-2 py-1"
            >
                <span class="w-7 text-[11px] font-semibold text-slate-500">{{
                    role.code
                }}</span>
                {{ role.name }}
                <select
                    v-model="assignmentsByRole[role.code]"
                    :aria-label="role.name"
                    class="ml-auto w-40 cursor-pointer rounded-md border border-slate-200 bg-white p-1.5 text-xs focus-visible:outline-teal-600"
                    :class="{
                        'font-semibold text-teal-800':
                            assignmentsByRole[role.code],
                    }"
                >
                    <option value="">Unassigned</option>
                    <option v-for="key in assignments" :key="key" :value="key">
                        {{ key }} · {{ options[key] }}
                    </option>
                </select>
            </label>
        </div>
        <p
            v-for="warning in warnings"
            :key="warning"
            class="text-xs text-amber-800"
        >
            {{ warning }}
        </p>
    </fieldset>
</template>
