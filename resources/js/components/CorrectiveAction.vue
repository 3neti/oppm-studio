<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { recordEscalation } from '@/routes/studio';

export type Escalation = {
    id: string;
    code: string;
    child: string;
    title: string;
    by: string;
    date: string;
    owner?: string;
    action?: string;
    due?: string;
    closedOn: string | null;
    requiresEvidence?: boolean;
};
const props = defineProps<{
    revision: string;
    issue: string;
    leader: string;
    entry?: Escalation;
}>();
const now = new Date();
const today = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
    .toISOString()
    .slice(0, 10);
const form = useForm({
    revision: props.revision,
    issue: props.issue,
    step: props.entry ? 'request' : 'acknowledge',
    date: props.entry?.date ?? today,
    due: '',
    action: '',
});
function save() {
    form.post(recordEscalation.url(), { preserveScroll: true });
}
</script>
<template>
    <div class="mt-2 text-xs">
        <p v-if="entry" class="font-semibold text-teal-800">
            Acknowledged by {{ entry.by }} · {{ entry.date }}
        </p>
        <div v-if="entry?.action" class="mt-1 rounded-lg bg-teal-50 p-2">
            <strong>{{ entry.owner }} · Due {{ entry.due }}</strong>
            <p>{{ entry.action }}</p>
            <p class="mt-1">Open for weekly review</p>
        </div>
        <form
            v-else-if="entry"
            class="mt-2 grid gap-2 rounded-lg bg-teal-50 p-2"
            @submit.prevent="save"
        >
            <label
                >Corrective action for {{ leader
                }}<textarea
                    v-model="form.action"
                    required
                    maxlength="160"
                    rows="2"
                    class="mt-1 block w-full rounded border border-slate-400 bg-white p-2 text-sm"
                />
            </label>
            <label
                >Deadline<input
                    v-model="form.due"
                    :min="form.date"
                    required
                    type="date"
                    class="mt-1 block w-full rounded border border-slate-400 bg-white p-2"
            /></label>
            <button
                :disabled="form.processing"
                class="cursor-pointer rounded-md bg-teal-800 p-2 font-semibold text-white disabled:opacity-50"
            >
                Request corrective action
            </button>
            <p>Saved in the parent plan. No message is sent.</p>
        </form>
        <details v-else>
            <summary
                class="cursor-pointer font-semibold text-teal-800 underline underline-offset-2"
            >
                Acknowledge issue
            </summary>
            <form
                class="mt-2 flex flex-wrap items-end gap-2"
                @submit.prevent="save"
            >
                <label
                    >Acknowledgment date<input
                        required
                        v-model="form.date"
                        type="date"
                        class="mt-1 block rounded border border-slate-400 p-2"
                /></label>
                <button
                    :disabled="form.processing"
                    class="cursor-pointer rounded bg-teal-800 p-2 font-semibold text-white"
                >
                    Acknowledge
                </button>
            </form>
        </details>
        <p v-if="form.hasErrors" role="alert" class="mt-1 text-red-800">
            {{ Object.values(form.errors)[0] }}
        </p>
    </div>
</template>
