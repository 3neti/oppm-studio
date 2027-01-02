<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch, nextTick } from 'vue';
import ExampleSheet from '@/components/ExampleSheet.vue';
import ScheduleRefinement from '@/components/ScheduleRefinement.vue';
import { downloadBlob } from '@/composables/organizationProfiles';
import {
    reviewRows,
    reviewedProposal,
    sections,
} from '@/composables/proposalReview';
import type {
    Proposal,
    Section,
    ReviewRow,
} from '@/composables/proposalReview';
import { setSchedule } from '@/composables/scheduleRefinement';
import { preview } from '@/routes/planning';
import { importYaml } from '@/routes/studio';
const props = defineProps<{
    source: Proposal;
    brief: string;
    hasWork: boolean;
}>();
const rows = ref(reviewRows(props.source));
const tab = ref<Section>('initiatives');
const priorDraft = ref<ReturnType<typeof reviewRows>>();
function acceptSplit(draft: ReturnType<typeof reviewRows>) {
    priorDraft.value = rows.value;
    rows.value = draft;
    editing.value = undefined;
    tab.value = 'risks';
}
function undoSplit() {
    if (priorDraft.value) {
        rows.value = priorDraft.value;
    }

    priorDraft.value = undefined;
    editing.value = undefined;
}
watch(
    rows,
    (_, previous) => {
        if (rows.value === previous) {
            priorDraft.value = undefined;
        }
    },
    { deep: true, flush: 'sync' },
);
const project = ref(props.source.project);
const leader = ref('');
const month = ref('');
const editing = ref<ReviewRow>();
const all = computed(() => Object.values(rows.value).flat());
const pending = computed(() =>
    all.value.filter((r) => r.decision === 'Pending'),
);
const rejected = computed(() =>
    all.value.filter((r) => r.decision === 'Rejected'),
);
const changed = (r: ReviewRow) =>
    JSON.stringify(r.item) !== JSON.stringify(r.original);
const acceptedChanges = computed(() =>
    all.value.filter((r) => r.decision === 'Accepted' && changed(r)),
);
const result = computed(() =>
    reviewedProposal({ ...props.source, project: project.value }, rows.value),
);
const outcome = ref(props.source.execution.outcome);
const busy = ref(false);
const error = ref('');
const final = ref<{
    yaml: string;
    elements: InstanceType<typeof ExampleSheet>['$props']['elements'];
}>();
const proof = ref<HTMLElement>();
const issue = computed(() => {
    if (pending.value.length) {
        return 'Review each proposal or accept the remaining items.';
    }

    const p = result.value;

    if (
        !p.initiatives.length ||
        !p.key_results.length ||
        !p.stakeholders.length ||
        !p.dashboard.length
    ) {
        return 'Keep at least one objective, role, task and measure.';
    }

    if (!p.dashboard.some((m) => m.label === outcome.value)) {
        return 'Choose an accepted outcome measure.';
    }

    const missing = p.initiatives.find((t) => !t.key_results.length);

    if (missing) {
        return 'Assign an objective to ' + missing.title;
    }

    const unassigned = [...p.initiatives, ...p.risks].find(
        (t) =>
            !Object.values(t.raci).some((v) => v.includes('R')) ||
            !Object.values(t.raci).some((v) => v.includes('A')),
    );

    if (unassigned) {
        return (
            'Assign Responsible and Accountable roles for ' + unassigned.title
        );
    }

    if (!month.value || !leader.value.trim() || !project.value.trim()) {
        return 'Enter the project, leader and start month.';
    }

    return '';
});
watch(
    [rows, project, leader, month, outcome],
    () => {
        final.value = undefined;
        error.value = '';
    },
    { deep: true, flush: 'sync' },
);
watch(
    () => result.value.execution.outcome,
    (next, old) => {
        if (next && outcome.value === old) {
            outcome.value = next;
        }
    },
);
function acceptRemaining() {
    for (const r of pending.value) {
        if (!changed(r)) {
            r.decision = 'Accepted';
        }
    }
}
function edit(r: ReviewRow) {
    editing.value = editing.value === r ? undefined : r;

    if (editing.value) {
        r.decision = 'Pending';
    }
}
async function build() {
    if (issue.value || busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        const p = result.value;
        const proposal = {
            ...p,
            execution: {
                ...p.execution,
                outcome: outcome.value,
                leads: p.execution.leads.filter((l) => l !== outcome.value),
            },
        };
        const response = await fetch(preview.url(), {
            method: 'POST',
            credentials: 'omit',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({
                brief: props.brief,
                proposal: JSON.stringify({ proposal }),
                format: 'day0',
                month: month.value,
                leader: leader.value.trim(),
            }),
        });

        if (!response.ok) {
            error.value =
                response.status === 422
                    ? (await response.json()).message
                    : 'Preview unavailable. Please retry.';

            return;
        }

        final.value = await response.json();
        await nextTick();
        proof.value?.focus();
        proof.value?.scrollIntoView({ block: 'start' });
    } catch {
        error.value = 'Unable to preview. Your decisions are still here.';
    } finally {
        busy.value = false;
    }
}
function open() {
    if (!final.value || busy.value) {
        return;
    }

    if (
        props.hasWork &&
        !window.confirm(
            'Replace the current Studio plan and clear undo history? Cancel to keep it.',
        )
    ) {
        return;
    }

    busy.value = true;
    router.post(
        importYaml.url(),
        { yaml: final.value.yaml },
        {
            onError: (e) => (error.value = Object.values(e)[0]),
            onFinish: () => (busy.value = false),
        },
    );
}
function download() {
    if (final.value) {
        downloadBlob(
            new Blob([final.value.yaml], { type: 'application/yaml' }),
            'day-0.yaml',
        );
    }
}
</script>
<template>
    <section
        class="my-4 rounded-xl border border-teal-900/20 bg-teal-50/50 p-4"
        aria-label="Proposal review"
    >
        <h3 class="text-xl font-semibold">Review proposals</h3>
        <p class="my-2" role="status">
            {{ pending.length }} pending ·
            {{ all.length - pending.length - rejected.length }} accepted ({{
                acceptedChanges.length
            }}
            modified) · {{ rejected.length }} rejected
        </p>
        <fieldset :disabled="busy" class="min-w-0">
            <ScheduleRefinement
                @approve-split="acceptSplit"
                :rows="rows"
                :months="source.months"
                @apply="
                    (changes, reverse) => setSchedule(rows, changes, reverse)
                "
            />
            <div
                v-if="priorDraft"
                role="status"
                class="mb-3 rounded-lg bg-teal-50 p-3"
            >
                <strong>Option B accepted into draft · M24</strong>
                <p>
                    Two engineers · No budget increase · Risks remain open.
                    Review remaining items before Day 0. Undo is available until
                    the next row edit.
                </p>
                <p
                    v-for="task in rows.initiatives.slice(6, 8)"
                    :key="task.item.title"
                >
                    {{ task.item.title }} ·
                    {{ task.item.tor_references?.join(' ') }}
                </p>
                <button
                    type="button"
                    class="font-semibold underline"
                    @click="undoSplit"
                >
                    Undo Option B
                </button>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="(label, key) in sections"
                    :key="key"
                    type="button"
                    :aria-pressed="tab === key"
                    class="rounded-md border px-3 py-2 aria-pressed:bg-teal-900 aria-pressed:text-white"
                    @click="
                        tab = key;
                        editing = undefined;
                    "
                >
                    {{ label }} ·
                    {{
                        rows[key].filter((r) => r.decision === 'Pending').length
                    }}
                </button>
            </div>
            <p class="my-3 text-sm">
                Rejected roles and objectives lose their links. Rejecting a
                measure removes its checkpoints. Review the final sheet before
                opening Studio.
            </p>
            <div
                :key="tab"
                class="max-h-[26rem] overflow-auto rounded-lg border bg-white"
            >
                <article
                    v-for="(r, i) in rows[tab]"
                    :key="i"
                    class="border-b p-3"
                    :aria-label="sections[tab] + ' ' + (i + 1)"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0 flex-1 basis-64 wrap-anywhere">
                            <strong
                                :class="{
                                    'line-through': r.decision === 'Rejected',
                                }"
                                >{{ i + 1 }}.
                                {{
                                    r.item.title ||
                                    r.item.short_label ||
                                    r.item.name ||
                                    r.item.label ||
                                    r.item.metric ||
                                    r.item.note
                                }}</strong
                            >
                            <p v-if="r.item.code || r.item.id">
                                {{ r.item.code || r.item.id }}
                            </p>
                            <p v-if="r.item.start">
                                Months {{ r.item.start }}–{{ r.item.end }} ·
                                {{ r.item.key_results?.join(', ') }}
                            </p>
                            <p
                                v-for="line in r.item.tor_references"
                                :key="line"
                            >
                                {{ line }}
                            </p>
                            <p v-if="r.item.status">
                                Risk status · {{ r.item.status }}
                            </p>
                            <p v-if="r.item.target !== undefined">
                                Target {{ r.item.target }}
                                {{
                                    r.item.period
                                        ? '· Month ' + r.item.period
                                        : ''
                                }}
                            </p>
                            <p v-if="r.item.review_day">
                                Review M{{ r.item.review_day }} ·
                                {{ r.item.target_or_threshold }}
                            </p>
                            <p v-if="r.item.raci" class="text-xs">
                                {{
                                    Object.entries(r.item.raci)
                                        .filter(([, v]) => v)
                                        .map(([k, v]) => k + ' ' + v)
                                        .join(' · ')
                                }}
                            </p>
                            <span
                                class="font-semibold"
                                :class="
                                    r.decision === 'Rejected'
                                        ? 'text-red-800'
                                        : r.decision === 'Pending'
                                          ? 'text-amber-800'
                                          : 'text-teal-800'
                                "
                                >{{ r.decision
                                }}{{ changed(r) ? ' · Modified' : '' }}</span
                            >
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="
                                    r.decision = 'Accepted';
                                    editing = undefined;
                                "
                            >
                                Accept
                            </button>
                            <button type="button" @click="edit(r)">
                                {{ editing === r ? 'Close' : 'Modify' }}
                            </button>
                            <button
                                type="button"
                                @click="
                                    r.decision = 'Rejected';
                                    editing = undefined;
                                "
                            >
                                Reject
                            </button>
                        </div>
                    </div>
                    <div
                        v-if="editing === r"
                        class="mt-3 grid gap-2"
                        @input="r.decision = 'Pending'"
                    >
                        <label
                            v-for="key in (
                                [
                                    'title',
                                    'name',
                                    'short_label',
                                    'label',
                                    'note',
                                    'target_or_threshold',
                                ] as const
                            ).filter((k) => r.item[k] !== undefined)"
                            :key="key"
                            >{{ key.replaceAll('_', ' ')
                            }}<input v-model="r.item[key]"
                        /></label>
                        <label v-if="tab === 'key_results'"
                            >Objective target<input v-model="r.item.target"
                        /></label>
                        <div class="flex flex-wrap gap-3">
                            <label
                                v-for="key in (
                                    [
                                        'start',
                                        'end',
                                        'review_day',
                                        'period',
                                    ] as const
                                ).filter((k) => r.item[k] !== undefined)"
                                :key="key"
                                >{{ key.replaceAll('_', ' ') }} month<input
                                    v-model.number="r.item[key]"
                                    type="number"
                                    min="1"
                                    :max="source.months"
                            /></label>
                            <label
                                v-if="
                                    tab === 'dashboard' || tab === 'checkpoints'
                                "
                                >Target<input
                                    v-model.number="r.item.target"
                                    type="number"
                                    min="1"
                            /></label>
                        </div>
                        <div
                            v-if="r.item.key_results"
                            class="flex flex-wrap gap-3"
                        >
                            <label
                                v-for="g in rows.key_results.filter(
                                    (g) => g.decision !== 'Rejected',
                                )"
                                :key="g.item.id"
                                ><input
                                    v-model="r.item.key_results"
                                    type="checkbox"
                                    :value="g.item.id"
                                />
                                {{ g.item.short_label }}</label
                            >
                        </div>
                        <div
                            v-if="r.item.objective_impact"
                            class="flex flex-wrap gap-3"
                        >
                            <label
                                v-for="g in rows.key_results.filter(
                                    (g) => g.decision !== 'Rejected',
                                )"
                                :key="g.item.id"
                                >{{ g.item.short_label }}
                                <select
                                    v-model="
                                        r.item.objective_impact[g.item.id!]
                                    "
                                >
                                    <option value="">No impact</option>
                                    <option value="direct">Direct</option>
                                    <option value="indirect">Indirect</option>
                                </select>
                            </label>
                        </div>
                        <div v-if="r.item.raci" class="flex flex-wrap gap-3">
                            <label
                                v-for="role in rows.stakeholders.filter(
                                    (s) => s.decision !== 'Rejected',
                                )"
                                :key="role.item.code"
                                >{{ role.item.name }}
                                <select v-model="r.item.raci[role.item.code!]">
                                    <option
                                        v-for="value in [
                                            '',
                                            'A/R',
                                            'A',
                                            'R',
                                            'C',
                                            'I',
                                        ]"
                                        :key="value"
                                        :value="value"
                                    >
                                        {{ value || '—' }}
                                    </option>
                                </select></label
                            >
                        </div>
                        <button
                            type="button"
                            class="justify-self-start"
                            @click="
                                r.item = JSON.parse(JSON.stringify(r.original));
                                r.decision = 'Pending';
                            "
                        >
                            Restore original
                        </button>
                    </div>
                </article>
            </div>
            <button type="button" class="my-3" @click="acceptRemaining">
                Accept remaining unmodified proposals
            </button>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label>Project<input v-model="project" maxlength="48" /></label>
                <label
                    >Project leader<input
                        v-model="leader"
                        placeholder="Name or role"
                        maxlength="36"
                /></label>
                <label>Start month<input v-model="month" type="month" /></label>
                <label
                    >Outcome measure<select v-model="outcome">
                        <option
                            v-for="m in rows.dashboard.filter(
                                (m) => m.decision !== 'Rejected',
                            )"
                            :key="m.item.label"
                        >
                            {{ m.item.label }}
                        </option>
                    </select></label
                >
            </div>
            <p class="my-2">
                {{
                    issue ||
                    'All decisions recorded. The calendar begins on the first day of the selected month.'
                }}
            </p>
            <button
                type="button"
                class="primary"
                :disabled="!!issue || busy"
                @click="build"
            >
                Preview Day 0
            </button>
            <div v-if="final" ref="proof" tabindex="-1" class="mt-4">
                <h3 class="text-xl font-semibold">
                    Day 0 · Ready for approval
                </h3>
                <p>
                    {{ result.initiatives.length }} tasks ·
                    {{ result.risks.length }} risks · {{ source.months }} months
                    · No progress recorded
                </p>
                <ExampleSheet title="Day 0" :elements="final.elements" />
                <div class="mt-3 flex flex-wrap gap-2">
                    <button class="primary" type="button" @click="open">
                        Approve and open in Studio</button
                    ><button type="button" @click="download">
                        Download Day 0 YAML
                    </button>
                </div>
            </div>
        </fieldset>
        <p role="alert" class="text-red-800">{{ error }}</p>
    </section>
</template>
<style scoped>
button,
input:not([type='checkbox']),
select {
    padding: 0.5rem;
    border: 1px solid #90aea7;
    border-radius: 0.45rem;
    background: white;
    color: #174c45;
    max-width: 100%;
}
label > input:not([type='checkbox']),
label > select {
    display: block;
    width: 100%;
}
button.primary,
button[aria-pressed='true'] {
    background: #064b42;
    color: white;
}
button:disabled {
    opacity: 0.5;
}
button:hover {
    border-color: #082825;
}
</style>
