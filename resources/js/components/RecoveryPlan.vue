<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Escalation } from '@/components/CorrectiveAction.vue';
import { recordRecovery } from '@/routes/studio';

type Stage =
    | 'Submitted'
    | 'Reopened'
    | 'Accepted'
    | 'Evidence submitted'
    | 'Evidence returned'
    | 'Closed';
export type Recovery = Escalation & {
    version: string;
    status: Stage | 'Requested';
    history: {
        status: Stage;
        id: string;
        actor: string;
        at: string;
        plan?: string;
        finish?: string;
        feedback?: string;
        completed?: string;
        reference?: string;
        evidence?: string;
        review?: string;
    }[];
};
const props = defineProps<{
    thread: Recovery;
    parent: boolean;
    revision: string;
    editable: boolean;
}>();
const reopening = ref(false);
const latest = computed(() => props.thread.history.at(-1));
const previous = props.thread.history.filter((item) => item.plan).at(-1);
const evidenceStage = computed(() =>
    ['Evidence submitted', 'Evidence returned', 'Closed'].includes(
        props.thread.status,
    ),
);
const earlier = ref(false);
const events = computed(() =>
    earlier.value ? props.thread.history : props.thread.history.slice(-3),
);
const form = useForm({
    id: props.thread.id,
    version: props.thread.version,
    step: 'submit',
    plan: previous?.plan ?? '',
    finish: previous?.finish ?? '',
    feedback: '',
    evidence: '',
    completed: '',
    reference: '',
    review: '',
});
function save(step: string) {
    form.step = step;
    form.transform((data) => ({ ...data, revision: props.revision })).post(
        recordRecovery.url(),
        { preserveScroll: true },
    );
}
</script>
<template>
    <article
        class="rounded-xl border border-teal-900/15 bg-white p-4 text-[13px] leading-snug wrap-anywhere"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2 text-xs font-semibold"
        >
            <span
                class="rounded-full px-2 py-1"
                :class="
                    thread.closedOn || thread.status === 'Accepted'
                        ? 'bg-teal-100 text-teal-900'
                        : ['Reopened', 'Evidence returned'].includes(
                                thread.status,
                            )
                          ? 'bg-amber-100 text-amber-950'
                          : 'bg-sky-100 text-sky-900'
                "
                >{{
                    thread.closedOn && thread.status !== 'Closed'
                        ? 'Done'
                        : thread.status
                }}</span
            >
            <span>Due {{ thread.due }}</span>
        </div>
        <h3 class="my-2 text-base font-bold">{{ thread.title }}</h3>
        <p>{{ thread.action }}</p>
        <p class="mt-2 text-xs text-slate-600">
            {{ thread.by }} → {{ thread.owner }} · {{ thread.date }}
        </p>
        <button
            v-if="thread.history.length > 3"
            :aria-expanded="earlier"
            class="mt-3 cursor-pointer text-xs font-bold text-teal-800 underline"
            @click="earlier = !earlier"
        >
            {{
                earlier
                    ? 'Show latest three'
                    : 'Show full history (' + thread.history.length + ')'
            }}
        </button>
        <ol aria-label="Recovery history">
            <li
                v-for="event in events"
                :key="event.id"
                class="mt-3 border-l-2 pl-3"
                :class="
                    ['Reopened', 'Evidence returned'].includes(event.status)
                        ? 'border-amber-600'
                        : 'border-teal-700'
                "
            >
                <strong>{{ event.status }} · {{ event.actor }}</strong>
                <p class="text-xs text-slate-600">
                    {{ new Date(event.at).toLocaleString() }}
                </p>
                <p
                    v-if="event.plan || event.feedback"
                    class="my-1 whitespace-pre-wrap"
                >
                    {{ event.plan || event.feedback }}
                </p>
                <div
                    v-if="event.evidence"
                    class="mt-2 rounded-lg bg-teal-50 p-2"
                >
                    <strong>Completed {{ event.completed }}</strong>
                    <p class="my-1 whitespace-pre-wrap">{{ event.evidence }}</p>
                    <p class="text-xs">Reference · {{ event.reference }}</p>
                </div>
                <p v-if="event.review" class="mt-1 whitespace-pre-wrap">
                    {{ event.review }}
                </p>
                <p v-if="event.finish" class="text-xs font-semibold">
                    Proposed finish · {{ event.finish }}
                    <span
                        v-if="thread.due && event.finish > thread.due"
                        class="text-amber-900"
                        >· After deadline</span
                    >
                </p>
            </li>
        </ol>
        <p v-if="thread.closedOn && thread.status !== 'Closed'" class="mt-3">
            Closed in review · {{ thread.closedOn }}
        </p>
        <p v-else-if="!editable" class="mt-3">
            Use Update Progress to respond.
        </p>
        <form
            v-else-if="
                !parent &&
                (thread.status === 'Accepted' ||
                    thread.status === 'Evidence returned')
            "
            class="mt-4 grid gap-3"
            @submit.prevent="save('evidence')"
        >
            <label class="font-semibold"
                >Completion date<input
                    v-model="form.completed"
                    required
                    type="date"
                    :min="thread.date"
                    class="mt-1 block w-full rounded-lg border border-slate-400 p-2"
            /></label>
            <label class="font-semibold"
                >Completion evidence<textarea
                    required
                    maxlength="800"
                    rows="4"
                    v-model="form.evidence"
                    placeholder="Describe the deliverable, the test result and who verified it."
                    class="mt-1 block w-full rounded-lg border border-slate-400 p-2 font-normal"
                />
            </label>
            <label class="font-semibold"
                >Document reference<input
                    required
                    maxlength="200"
                    v-model="form.reference"
                    placeholder="Report ID, file name or link"
                    class="mt-1 block w-full rounded-lg border border-slate-400 p-2 font-normal"
            /></label>
            <p class="text-xs text-slate-600">
                Text reference only. Share the file separately.
            </p>
            <button
                :disabled="form.processing"
                class="cursor-pointer rounded-lg bg-teal-800 p-2 font-bold text-white"
            >
                {{
                    thread.status === 'Accepted'
                        ? 'Submit evidence'
                        : 'Resubmit evidence'
                }}
            </button>
        </form>
        <form
            v-else-if="!parent && (!latest || latest.status === 'Reopened')"
            class="mt-4 grid gap-3"
            @submit.prevent="save('submit')"
        >
            <label class="font-semibold"
                >Recovery plan<textarea
                    v-model="form.plan"
                    required
                    maxlength="800"
                    rows="5"
                    class="mt-1 block w-full rounded-lg border border-slate-400 p-2 font-normal"
                    placeholder="What will you deliver, and how will you close the gap?"
                />
            </label>
            <label class="font-semibold"
                >Proposed finish<input
                    v-model="form.finish"
                    required
                    type="date"
                    :min="thread.date"
                    class="mt-1 block w-full rounded-lg border border-slate-400 p-2"
            /></label>
            <button
                :disabled="form.processing"
                class="cursor-pointer rounded-lg bg-teal-800 p-2 font-bold text-white"
            >
                {{ latest ? 'Resubmit plan' : 'Submit recovery plan' }}
            </button>
        </form>
        <div
            v-else-if="
                parent &&
                [
                    'Submitted',
                    'Accepted',
                    'Evidence submitted',
                    'Closed',
                ].includes(thread.status)
            "
            class="mt-4"
        >
            <form v-if="reopening" @submit.prevent="save('reopen')">
                <label class="font-semibold"
                    >{{
                        evidenceStage
                            ? 'Evidence requested'
                            : 'Revision requested'
                    }}<textarea
                        v-model="form.feedback"
                        required
                        maxlength="400"
                        rows="3"
                        class="mt-1 block w-full rounded-lg border border-slate-400 p-2 font-normal"
                    />
                </label>
                <div class="mt-2 flex gap-3">
                    <button
                        :disabled="form.processing"
                        class="cursor-pointer rounded-lg bg-amber-800 p-2 font-bold text-white"
                    >
                        Reopen with feedback</button
                    ><button type="button" @click="reopening = false">
                        Cancel
                    </button>
                </div>
            </form>
            <div v-else class="grid gap-2">
                <form
                    v-if="thread.status === 'Evidence submitted'"
                    class="grid gap-2"
                    @submit.prevent="save('close')"
                >
                    <label class="font-semibold"
                        >Review note<textarea
                            v-model="form.review"
                            required
                            maxlength="400"
                            rows="3"
                            placeholder="What did you verify against the accepted plan?"
                            class="mt-1 block w-full rounded-lg border border-slate-400 p-2 font-normal"
                        />
                    </label>
                    <button
                        :disabled="form.processing"
                        class="cursor-pointer rounded-lg bg-teal-800 p-2 font-bold text-white"
                    >
                        Close corrective action
                    </button>
                </form>
                <button
                    v-if="thread.status === 'Submitted'"
                    :disabled="form.processing"
                    class="flex-1 cursor-pointer rounded-lg bg-teal-800 p-2 font-bold text-white"
                    @click="save('accept')"
                >
                    Accept plan
                </button>
                <button
                    :disabled="form.processing"
                    class="flex-1 cursor-pointer rounded-lg border border-teal-800 p-2 font-semibold"
                    @click="reopening = true"
                >
                    Reopen
                </button>
            </div>
        </div>
        <p
            v-if="!thread.closedOn && thread.status === 'Accepted'"
            class="mt-3 text-teal-800"
        >
            Plan accepted. Completion evidence is required for closure.
        </p>
        <p
            v-if="!parent && thread.status === 'Evidence submitted'"
            class="mt-3 text-teal-800"
        >
            Awaiting review by {{ thread.by }}.
        </p>
        <p v-if="thread.status === 'Closed'" class="mt-3 text-teal-800">
            Closed after evidence review · {{ thread.closedOn }}
        </p>
        <p v-if="form.hasErrors" role="alert" class="mt-2 text-red-800">
            {{ Object.values(form.errors)[0] }}
        </p>
    </article>
</template>
