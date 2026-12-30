<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import StudioSetupEditor from '@/components/StudioSetupEditor.vue';

import type { SetupRisk } from '@/components/StudioSetupRisks.vue';
const props = defineProps<{
    tasks: {
        title: string;
        key_results: string[];
        raci: Record<string, string>;
    }[];
    risks: SetupRisk[];
    objectives: { label: string }[];
    roles: { code: string; name: string }[];
    height: number;
}>();
const emit = defineEmits<{
    impact: [row: number, id: string, value: 'direct' | 'indirect' | ''];
    link: [row: number, links: string[]];
    assign: [row: number, code: string, value: string];
    message: [text: string];
}>();
const choices = [
    ['R', 'Responsible'],
    ['A', 'Accountable'],
    ['A/R', 'Accountable and responsible'],
    ['C', 'Consulted'],
    ['I', 'Informed'],
    ['', 'Clear'],
] as const;
const rows = computed(() => [
    ...props.tasks.map((task, index) => ({
        name: 'Task ' + (index + 1),
        y: 96.375 + index * props.height,
        height: props.height,
        raci: task.raci,
        links: task.key_results,
        impact: undefined,
    })),
    ...props.risks.map((risk, index) => ({
        name: 'Risk ' + risk.id,
        y: 322.125 + index * 9.75,
        height: 9.75,
        raci: risk.raci,
        links: Object.keys(risk.objective_impact),
        impact: risk.objective_impact,
    })),
]);
const selection = ref<{ row: number; column: number }>();
const picker = ref<HTMLDivElement>();
const selected = computed(() => {
    if (!selection.value) {
        return;
    }

    const { row, column } = selection.value;
    const role = props.roles[column];
    const task = rows.value[row];

    if (!task || !role) {
        return;
    }

    return { row, role, task, value: task.raci[role.code] ?? '' };
});
watch(
    () => [props.tasks.length, props.roles.length, props.risks.length],
    () => {
        selection.value = undefined;
    },
);
function toggle(row: number, index: number) {
    const { links, impact } = rows.value[row];
    const id = 'G' + (index + 1);

    if (impact) {
        emit(
            'impact',
            row - props.tasks.length,
            id,
            impact[id] === 'direct'
                ? 'indirect'
                : impact[id] === 'indirect'
                  ? ''
                  : 'direct',
        );

        return;
    }

    if (links.includes(id) && links.length === 1) {
        emit(
            'message',
            'Each task needs an objective. Link another one before removing this circle.',
        );

        return;
    }

    emit(
        'link',
        row,
        links.includes(id)
            ? links.filter((link) => link !== id)
            : [...links, id].sort(),
    );
}
let trigger: SVGElement | undefined;
function close() {
    selection.value = undefined;
    trigger?.focus({ preventScroll: true });
}
async function open(row: number, column: number, event: Event) {
    trigger = event.currentTarget as SVGElement;
    selection.value = { row, column };
    await nextTick();
    picker.value?.scrollIntoView({ block: 'nearest' });
    const current = picker.value?.querySelector<HTMLButtonElement>(
        'button[aria-pressed=true]:enabled',
    );
    (
        current ??
        picker.value?.querySelector<HTMLButtonElement>(
            'button[aria-pressed]:enabled',
        )
    )?.focus({ preventScroll: true });
}
function choose(value: string) {
    if (!selected.value) {
        return;
    }

    const { row, role } = selected.value;
    emit('assign', row, role.code, value);
    close();
}
</script>
<template>
    <g>
        <g
            v-for="(task, row) in rows"
            :key="row"
            :transform="'translate(0 ' + task.y + ')'"
        >
            <g
                v-for="(objective, i) in objectives"
                :key="i"
                :transform="
                    'translate(' + (36 + (57 * i) / objectives.length) + ' 0)'
                "
                role="button"
                tabindex="0"
                class="cell"
                :aria-pressed="task.links.includes('G' + (i + 1))"
                :aria-label="
                    task.name +
                    ' objective ' +
                    (i + 1) +
                    ' ' +
                    objective.label +
                    (task.impact
                        ? ' ' + (task.impact['G' + (i + 1)] || 'none')
                        : '')
                "
                @click="toggle(row, i)"
                @keydown.enter.prevent="toggle(row, i)"
                @keydown.space.prevent="toggle(row, i)"
            >
                <title>
                    {{ task.name }} ·
                    {{ objective.label || 'Objective ' + (i + 1) }} ·
                    {{
                        task.impact
                            ? 'Cycle direct, indirect or none'
                            : 'Click to change assignment'
                    }}
                </title>
                <rect :width="57 / objectives.length" :height="task.height" />
                <circle
                    v-if="!task.links.includes('G' + (i + 1))"
                    :cx="0.75 + 28.5 / objectives.length"
                    :cy="0.375 + task.height / 2"
                    r="2.55"
                    fill="none"
                    stroke="#0f766e"
                    stroke-dasharray="1.5 1"
                />
            </g>
            <g
                v-for="(role, i) in roles"
                :key="role.code"
                class="cell"
                role="button"
                tabindex="0"
                :aria-label="
                    task.name +
                    ' RACI ' +
                    role.code +
                    ' ' +
                    (task.raci[role.code] || 'unassigned')
                "
                :aria-expanded="
                    selection?.row === row && selection.column === i
                "
                @click="open(row, i, $event)"
                @keydown.enter.prevent="open(row, i, $event)"
                @keydown.space.prevent="open(row, i, $event)"
            >
                <title>
                    {{ task.name }} · {{ role.name || role.code }} · Choose
                    responsibility
                </title>
                <rect
                    :x="620.25 + (93.75 * i) / roles.length"
                    :width="93.75 / roles.length"
                    :height="task.height"
                />
            </g>
        </g>
        <g v-if="selected">
            <rect
                x="31"
                y="41"
                width="690"
                height="533"
                fill="transparent"
                @click="close()"
            />
            <StudioSetupEditor
                x="425"
                :y="
                    Math.min(
                        146,
                        Math.max(
                            52,
                            selected.task.y + selected.task.height / 2 - 64,
                        ),
                    )
                "
                width="192"
                height="170"
            >
                <div
                    ref="picker"
                    role="group"
                    aria-label="RACI assignment"
                    class="rounded-md border border-teal-700 bg-white p-2 text-[9px] leading-tight whitespace-normal text-slate-800"
                    @keydown.esc.stop.prevent="close()"
                >
                    <div class="mb-1 flex items-center justify-between gap-1">
                        <strong class="truncate text-teal-900"
                            >{{ selected.task.name }} ·
                            {{
                                selected.role.name || selected.role.code
                            }}</strong
                        >
                        <button aria-label="Close RACI" @click="close()">
                            ✕
                        </button>
                    </div>
                    <button
                        v-for="[code, label] in choices"
                        :key="code"
                        class="flex w-full items-center gap-2 rounded p-1 text-left hover:bg-slate-100 disabled:opacity-50 aria-pressed:bg-teal-100 aria-pressed:text-teal-900"
                        :aria-pressed="selected.value === code"
                        :disabled="
                            !code &&
                            (!selected.value ||
                                Object.keys(selected.task.raci).length === 1)
                        "
                        @click="choose(code)"
                    >
                        <strong class="w-5">{{ code || '—' }}</strong
                        >{{ label }}
                    </button>
                    <p
                        v-if="
                            selected.value &&
                            Object.keys(selected.task.raci).length === 1
                        "
                        class="mt-1 text-[8px]"
                    >
                        Assign another role before clearing this one.
                    </p>
                </div>
            </StudioSetupEditor>
        </g>
    </g>
</template>
<style scoped>
@reference "../../css/app.css";
.cell {
    @apply cursor-pointer;
}
.cell rect {
    @apply fill-transparent;
}
.cell circle {
    opacity: 0;
}
.cell:is(:focus-visible, :hover, [aria-expanded='true']) rect {
    @apply fill-teal-500/15 stroke-teal-700;
}
.cell:is(:focus-visible, :hover) circle {
    opacity: 1;
}
</style>
