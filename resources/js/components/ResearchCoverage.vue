<script setup lang="ts">
import { ref, computed } from 'vue';
import type {
    ResearchMember,
    ResearchTask,
    liveResearchRows,
} from '@/composables/planningBrief';
import type { raciCoverage } from '@/composables/researchRaci';
import EffortReview from './EffortReview.vue';
import WorkloadBalance from './WorkloadBalance.vue';
const props = defineProps<{
    report: ReturnType<typeof raciCoverage>;
    leader: string;
    rows: ReturnType<typeof liveResearchRows>;
    team: ResearchMember[];
    months: number;
    editing?: number;
    pending: number;
}>();
const limit = defineModel<number>('limit', { required: true });
const emit = defineEmits<{
    inspect: [index: number];
    stage: [index: number, patch: Partial<ResearchTask>];
}>();
const hours = ref(false);
const panel = ref<HTMLDialogElement>();
const indices = computed(() => [
    ...new Set(
        props.report.people.flatMap((person) =>
            person.windows.flatMap((w) => w.indices),
        ),
    ),
]);
function stage(index: number, patch: Partial<ResearchTask>) {
    panel.value?.close();
    emit('stage', index, patch);
}
const issues = computed(() =>
    props.report.tasks.filter(
        (t) => t.missing.length || t.conflicts.length || !t.valid,
    ),
);
function inspect(index: number) {
    panel.value?.close();
    emit('inspect', index);
}
</script>
<template>
    <div>
        <button
            type="button"
            class="rounded-lg border border-teal-700 px-2 py-2 text-xs font-semibold text-teal-900"
            @click="panel?.showModal()"
        >
            RACI review
            <span v-if="issues.length || report.overlaps" class="text-amber-800"
                >●</span
            >
        </button>
        <dialog
            ref="panel"
            aria-labelledby="coverage-heading"
            class="m-auto max-h-[90dvh] w-[min(94vw,44rem)] rounded-2xl bg-white text-teal-950 shadow-xl backdrop:bg-slate-950/50"
        >
            <header
                class="sticky top-0 flex items-center justify-between bg-teal-950 px-4 py-3 text-white"
            >
                <div>
                    <h2 id="coverage-heading" class="font-bold">
                        RACI coverage &amp; workload
                    </h2>
                    <p class="text-xs text-teal-100">
                        {{ report.tasks.length }} tasks ·
                        {{ pending }} undecided ·
                        {{
                            editing === undefined
                                ? 'Rejected tasks excluded'
                                : 'Includes unsaved edits'
                        }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded border border-teal-500 px-2 py-1 text-sm"
                    @click="panel?.close()"
                >
                    Close
                </button>
            </header>
            <div class="space-y-4 p-4 text-sm">
                <div class="flex gap-1 rounded-lg bg-teal-50 p-1">
                    <button
                        v-for="tab in ['Assignments', 'Person-hours']"
                        :key="tab"
                        type="button"
                        class="flex-1 rounded-md py-2 text-sm font-semibold aria-pressed:bg-teal-800 aria-pressed:text-white"
                        :aria-pressed="hours === (tab === 'Person-hours')"
                        @click="hours = tab === 'Person-hours'"
                    >
                        {{ tab }}
                    </button>
                </div>
                <EffortReview v-if="hours" :report="report" :months="months" />
                <template v-else>
                    <div class="grid grid-cols-3 gap-2 text-xs">
                        <div
                            v-for="(value, label) in {
                                'Tasks using defaults': report.defaults,
                                'Task conflicts': report.conflicts,
                                'People above limit': report.overlaps,
                            }"
                            :key="label"
                            class="rounded-lg p-2"
                            :class="
                                value
                                    ? 'bg-amber-50 text-amber-950'
                                    : 'bg-teal-50'
                            "
                        >
                            <strong class="block text-xl">{{ value }}</strong
                            >{{ label }}
                        </div>
                    </div>
                    <div>
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <h3 class="font-bold">Team workload</h3>
                            <label class="text-xs"
                                >Default R limit
                                <select
                                    v-model.number="limit"
                                    class="rounded border border-teal-300 bg-white px-2 py-1"
                                >
                                    <option v-for="n in 12" :key="n" :value="n">
                                        {{ n }}
                                    </option>
                                </select></label
                            >
                        </div>
                        <p class="my-2 text-xs text-slate-600">
                            Peak counts concurrent Responsible tasks by month.
                            Check availability with the owner before changing
                            dates.
                        </p>
                        <table class="w-full text-center text-xs tabular-nums">
                            <thead>
                                <tr class="bg-teal-50">
                                    <th class="p-2 text-left">Team member</th>
                                    <th
                                        v-for="r in [
                                            'R',
                                            'A',
                                            'C',
                                            'I',
                                            'Peak',
                                        ]"
                                        :key="r"
                                        class="px-1"
                                    >
                                        {{ r }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="person in report.people"
                                    :key="person.name"
                                    class="border-b border-teal-100"
                                >
                                    <th class="p-2 text-left wrap-anywhere">
                                        {{ person.name
                                        }}<span
                                            class="block text-[11px] font-normal text-slate-600"
                                            >{{
                                                person.profile
                                                    ? person.profile.basis +
                                                      ' · M' +
                                                      person.profile.from +
                                                      '–' +
                                                      person.profile.to
                                                    : 'Default'
                                            }}
                                            · limit {{ person.limit }}</span
                                        >
                                    </th>
                                    <td
                                        v-for="(count, key) in person.counts"
                                        :key="key"
                                    >
                                        {{ count }}
                                    </td>
                                    <td
                                        :class="
                                            person.windows.length
                                                ? 'bg-amber-100 font-bold'
                                                : ''
                                        "
                                    >
                                        {{ person.peak }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
                <div
                    v-for="person in report.people.filter(
                        (p) => p.windows.length,
                    )"
                    :key="person.name"
                    class="rounded-lg bg-amber-50 p-3 text-amber-950"
                >
                    <b>{{ person.name }} · check availability</b>
                    <div
                        v-for="w in person.windows"
                        :key="w.start"
                        class="mt-1 flex flex-wrap items-center gap-2 text-xs"
                    >
                        <strong v-if="!w.available">Unavailable</strong> Month
                        {{ w.start }}{{ w.start === w.end ? '' : '–' + w.end }}
                        <button
                            v-for="index in w.indices"
                            :key="index"
                            type="button"
                            class="rounded border border-amber-400 bg-white px-2 py-2 font-semibold disabled:opacity-50"
                            :disabled="
                                editing !== undefined && editing !== index
                            "
                            @click="inspect(index)"
                        >
                            Task {{ index + 1 }}
                        </button>
                    </div>
                </div>
                <WorkloadBalance
                    v-if="indices.length && editing === undefined"
                    :indices="indices"
                    :rows="rows"
                    :team="team"
                    :leader="leader"
                    :months="months"
                    :limit="limit"
                    @stage="stage"
                />
                <section v-if="!hours">
                    <h3 class="font-bold">Assignment checks</h3>
                    <p class="my-1 text-xs text-slate-600">
                        Blank R or A goes to {{ leader }}. Select a name to
                        confirm. Only R and A can share a person. C and I are
                        optional.
                    </p>
                    <p v-if="!report.tasks.length">No tasks to review.</p>
                    <p
                        v-else-if="!issues.length"
                        class="mt-2 rounded-lg bg-teal-50 p-3"
                    >
                        Every task has explicit R and A assignments. No role
                        conflicts.
                    </p>
                    <button
                        v-for="t in issues"
                        :key="t.index"
                        type="button"
                        class="mt-2 block w-full rounded-lg border border-slate-200 p-3 text-left hover:bg-teal-50 disabled:opacity-60"
                        :disabled="editing !== undefined && editing !== t.index"
                        @click="inspect(t.index)"
                    >
                        <strong>Task {{ t.index + 1 }} · {{ t.title }}</strong>
                        <span
                            v-for="problem in t.conflicts"
                            :key="problem"
                            class="block font-semibold text-rose-800"
                            >Conflict · {{ problem }}</span
                        >
                        <span
                            v-if="t.missing.length"
                            class="block text-amber-900"
                            >Confirm {{ t.missing.join(' and ') }} or reassign
                            →</span
                        >
                        <span v-if="!t.valid" class="block text-rose-800"
                            >Correct dates to include in peak counts.</span
                        >
                    </button>
                </section>
            </div>
        </dialog>
    </div>
</template>
