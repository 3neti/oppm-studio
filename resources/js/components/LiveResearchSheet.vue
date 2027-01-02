<script setup lang="ts">
import { computed, ref, watch, nextTick } from 'vue';
import { researchRange, researchRoles } from '@/composables/planningBrief';
import type {
    liveResearchRows,
    ResearchTask,
    ResearchMember,
} from '@/composables/planningBrief';
import { top, height } from '@/composables/sheetGeometry';
import ExampleSheet from './ExampleSheet.vue';
const props = defineProps<{
    roster: string[];
    team: ResearchMember[];
    leader: string;
    elements: InstanceType<typeof ExampleSheet>['$props']['elements'];
    rows: ReturnType<typeof liveResearchRows>;
    months: number;
    active?: number;
    count: number;
    notice: string;
}>();
function profile(name: string) {
    return props.team.find(
        (member) => member.name.toLowerCase() === name.toLowerCase(),
    );
}
const people = ref(false);
type Role = keyof typeof researchRoles;
const menu = ref<Role>();
const opensAbove = ref(false);
function toggleRoster(role: Role, event: MouseEvent) {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    opensAbove.value = box.bottom > window.innerHeight * 0.68;
    menu.value = menu.value === role ? undefined : role;
}
function closeRoster(role: Role) {
    menu.value = undefined;
    document.getElementById('team-' + role)?.focus({ preventScroll: true });
}
function chooseMember(index: number, role: Role, name: string) {
    emit('select', index, {
        owners: { ...props.rows[index].owners, [role]: name },
    });
    closeRoster(role);
}
watch([people, () => props.active], () => {
    menu.value = undefined;
});
const roles = Object.keys(researchRoles) as Role[];
defineExpose({ openOwners });
function openOwners(index: number, role: Role) {
    emit('select', index);
    nextTick(() => {
        if (props.active !== index) {
            return;
        }

        people.value = true;
        nextTick(() =>
            document
                .getElementById('research-' + role)
                ?.focus({ preventScroll: true }),
        );
    });
}
function person(row: (typeof props.rows)[number], role: Role) {
    return (
        row.owners?.[role]?.trim() ||
        (role === 'A' || role === 'R' ? props.leader : '')
    );
}
const pitch = computed(() => height / props.rows.length);
const compact = ref(false);
watch(
    () => props.active,
    (index) => {
        if (index !== undefined && matchMedia('(max-width: 640px)').matches) {
            compact.value = true;
        }
    },
    { once: true },
);

const emit = defineEmits<{
    select: [index: number, patch?: Partial<ResearchTask>];
}>();
const objectives = ['readiness', 'outcome'] as const;
const drag = ref<{
    pointer: number;
    index: number;
    anchor: number;
    month: number;
    expanded: boolean;
}>();
const selected = computed(() => drag.value?.index ?? props.active);
const painted = computed(() =>
    props.rows.map((row, i) => {
        const d = drag.value;

        if (!d || d.index !== i || d.month === d.anchor) {
            return row;
        }

        const { start_month: from, end_month: to } = researchRange(
            row.from,
            row.to,
            d.anchor,
            d.month,
            props.months,
        );

        return {
            ...row,
            from,
            to,
            status: 'editing' as const,
            periods: Array.from({ length: to - from + 1 }, (_, j) => from + j),
        };
    }),
);
const focus = computed(() =>
    selected.value === undefined ? null : painted.value[selected.value],
);
function at(e: PointerEvent, expanded: boolean) {
    const box = (e.currentTarget as Element).getBoundingClientRect();
    const cols = expanded ? 12 : props.months;
    const x = Math.min(
        cols - 1,
        Math.max(0, Math.floor(((e.clientX - box.left) * cols) / box.width)),
    );
    const rows = Math.ceil(props.months / cols);
    const y = Math.min(
        rows - 1,
        Math.max(0, Math.floor(((e.clientY - box.top) * rows) / box.height)),
    );

    return Math.min(props.months, 1 + x + cols * y);
}
function start(e: PointerEvent, index: number, expanded = false) {
    if (!e.isPrimary || e.button !== 0 || drag.value) {
        return;
    }

    const target = e.currentTarget as Element;
    target.setPointerCapture(e.pointerId);
    const anchor = at(e, expanded);
    drag.value = {
        pointer: e.pointerId,
        index,
        anchor,
        month: anchor,
        expanded,
    };
}
function move(e: PointerEvent) {
    const d = drag.value;

    if (d?.pointer === e.pointerId) {
        d.month = at(e, d.expanded);
    }
}
function finish(e: PointerEvent) {
    const d = drag.value;

    if (!d || d.pointer !== e.pointerId) {
        return;
    }

    move(e);
    drag.value = undefined;
    const row = props.rows[d.index];

    if (d.anchor === d.month) {
        emit('select', d.index);

        return;
    }

    emit(
        'select',
        d.index,
        researchRange(row.from, row.to, d.anchor, d.month, props.months),
    );
}
function cancel(e: PointerEvent) {
    if (drag.value?.pointer === e.pointerId) {
        drag.value = undefined;
    }
}
function assign(index: number, objective: ResearchTask['objective']) {
    emit(
        'select',
        index,
        props.rows[index].objective === objective ? undefined : { objective },
    );
}
const colors = {
    accepted: '#006750',
    modified: '#2457a0',
    editing: '#2457a0',
    rejected: '#a33243',
    undecided: '#77828c',
};
// Keep the shared sheet grid and source labels. Draw only the changing task cells locally.
const frame = computed(() =>
    props.elements.flatMap((item) => {
        const { tag, attrs } = item;
        const y = Number(attrs.y ?? attrs.cy);

        if (y > top && y < top + height) {
            if (tag === 'circle' || tag === 'rect') {
                return [];
            }

            if (tag === 'text') {
                const row = props.rows[Math.floor((y - top) / pitch.value)];

                if (
                    Number(attrs.x) >= 621 ||
                    Number(attrs.x) < 260 ||
                    row.status === 'rejected'
                ) {
                    return [];
                }

                return [
                    {
                        ...item,
                        attrs: {
                            ...attrs,
                            opacity: row.status === 'undecided' ? 0.42 : 1,
                        },
                    },
                ];
            }
        }

        if (
            tag === 'text' &&
            item.text?.includes('tasks complete,') &&
            y > 529
        ) {
            return [
                {
                    ...item,
                    text:
                        '0 of ' +
                        props.count +
                        ' tasks complete, 0 in progress, ' +
                        props.count +
                        ' pending.',
                },
            ];
        }

        return [item];
    }),
);
function lines(title: string) {
    const words = title.split(/\s+/);
    const result = [''];

    for (const word of words) {
        const i = result.length - 1;

        if (result[i].length + word.length > 38 && result[i] && i < 2) {
            result.push(word);
        } else {
            result[i] = (result[i] + ' ' + word).trim();
        }
    }

    return result;
}
</script>
<template>
    <aside
        aria-label="Live research sheet"
        class="live-sheet sticky top-0 z-10 mb-3 min-w-0 self-start border-b border-teal-900/20 bg-white py-2 lg:top-3 lg:border-0"
    >
        <div
            class="mb-2 flex flex-wrap items-center justify-between gap-1 text-sm"
        >
            <strong class="text-teal-950"
                >Live OPPM · {{ count }} of {{ rows.length }} included</strong
            >
            <slot />
            <button
                type="button"
                class="cursor-pointer text-xs font-semibold text-teal-800 underline"
                @click="compact = !compact"
            >
                {{ compact ? 'Full sheet' : 'Task grid' }}
            </button>
        </div>
        <ExampleSheet
            title="Live research"
            role="group"
            :elements="frame"
            :viewBox="compact ? '31 83 690 236' : '31 41 690 531'"
            class="max-h-[29dvh] rounded border border-slate-200 lg:max-h-[73dvh]"
        >
            <rect x="621" y="83" width="93" height="13" fill="#e0f2ef" />
            <text
                v-for="(role, j) in roles"
                :key="role"
                :x="633 + j * 23"
                y="92"
                text-anchor="middle"
                font-size="7"
                fill="#105754"
                >{{ role }}</text
            >
            <g
                v-for="(row, i) in painted"
                :key="i"
                :data-review-row="i + 1"
                :data-status="row.status"
                :transform="'translate(0 ' + (top + pitch * (i + 0.5)) + ')'"
                font-family="Arimo, sans-serif"
                :fill="colors[row.status]"
            >
                <rect
                    x="37"
                    :y="-pitch / 2 + 0.5"
                    width="677"
                    :height="pitch - 1"
                    :opacity="
                        selected === i
                            ? 0.14
                            : row.status === 'accepted' ||
                                row.status === 'modified'
                              ? 0.05
                              : 0
                    "
                />
                <rect
                    v-if="selected === i"
                    x="37"
                    :y="-pitch / 2 + 0.5"
                    width="2.5"
                    :height="pitch - 1"
                />
                <text
                    x="100"
                    y="2"
                    text-anchor="middle"
                    font-size="7"
                    font-weight="bold"
                    >{{ i + 1 }}</text
                >
                <text
                    v-if="row.status === 'rejected'"
                    x="110"
                    y="2"
                    font-size="7"
                    >Excluded from Day 0</text
                >
                <g v-else :opacity="row.status === 'undecided' ? 0.55 : 1">
                    <text
                        v-for="(line, j) in lines(row.title)"
                        :key="j"
                        x="110"
                        :y="
                            (j - (lines(row.title).length - 1) / 2) *
                                Math.min(7, pitch / 3) +
                            2
                        "
                        :font-size="Math.min(6.5, pitch / 3 - 0.5)"
                        :textLength="Math.min(123, line.length * 3)"
                        lengthAdjust="spacingAndGlyphs"
                        >{{ line }}</text
                    >
                    <text
                        x="236"
                        y="2"
                        font-size="5.3"
                        text-anchor="middle"
                        font-weight="bold"
                        class="capitalize"
                        >{{ row.status }}</text
                    >
                    <g
                        fill="none"
                        :stroke="colors[row.status]"
                        stroke-width=".9"
                    >
                        <circle
                            :cx="row.objective === 'readiness' ? 51 : 79.5"
                            cy="0"
                            r="2.6"
                        />
                        <rect
                            v-for="month in row.periods"
                            :key="month"
                            :x="351 + ((month - 0.5) * 270) / months - 2.5"
                            y="-2.5"
                            width="5"
                            height="5"
                        />
                    </g>
                </g>
                <rect
                    x="36.75"
                    :y="-pitch / 2"
                    width="678"
                    :height="pitch"
                    fill="transparent"
                    class="cursor-pointer hover:fill-teal-700/10"
                    role="button"
                    tabindex="0"
                    :aria-label="'Select task ' + (i + 1)"
                    @click="emit('select', i)"
                    @keydown.enter.prevent="emit('select', i)"
                    @keydown.space.prevent="emit('select', i)"
                />
                <template v-if="row.status !== 'rejected'">
                    <rect
                        v-for="(objective, k) in objectives"
                        :key="objective"
                        :x="36.75 + 28.5 * k"
                        :y="-pitch / 2"
                        width="28.5"
                        :height="pitch"
                        fill="transparent"
                        class="cursor-pointer hover:fill-blue-600/15"
                        role="button"
                        tabindex="0"
                        :aria-pressed="row.objective === objective"
                        :aria-label="'Task ' + (i + 1) + ' ' + objective"
                        @click="assign(i, objective)"
                        @keydown.enter.prevent="assign(i, objective)"
                        @keydown.space.prevent="assign(i, objective)"
                    />
                    <g
                        v-for="(role, j) in roles"
                        :key="role"
                        :transform="'translate(' + (633 + j * 23) + ' 0)'"
                        role="button"
                        tabindex="0"
                        class="cursor-pointer"
                        :aria-label="
                            'Task ' +
                            (i + 1) +
                            ' ' +
                            researchRoles[role] +
                            ' ' +
                            person(row, role)
                        "
                        @click="openOwners(i, role)"
                        @keydown.enter.prevent="openOwners(i, role)"
                        @keydown.space.prevent="openOwners(i, role)"
                    >
                        <rect
                            x="-11.5"
                            :y="-pitch / 2 + 0.5"
                            width="23"
                            :height="pitch - 1"
                            fill="#eff9f7"
                            class="hover:fill-teal-200"
                        />
                        <text
                            y="2"
                            text-anchor="middle"
                            font-weight="bold"
                            font-size="6"
                            >{{
                                profile(person(row, role))?.code ||
                                person(row, role)
                                    .split(/\s+/)
                                    .map((word) => word[0])
                                    .join('')
                                    .slice(0, 3)
                                    .toUpperCase() ||
                                '+'
                            }}</text
                        >
                    </g>
                    <rect
                        data-timeline
                        x="351"
                        :y="-pitch / 2"
                        width="270"
                        :height="pitch"
                        fill="transparent"
                        class="cursor-ew-resize touch-none hover:fill-teal-700/10"
                        @pointerdown="start($event, i)"
                        @pointermove="move"
                        @pointerup="finish"
                        @pointercancel="cancel"
                        @lostpointercapture="cancel"
                    />
                </template>
            </g>
        </ExampleSheet>
        <p role="status" class="mt-1 text-xs leading-5 text-slate-700">
            <template v-if="focus && selected !== undefined"
                ><b :style="{ color: colors[focus.status] }" class="capitalize"
                    >Task {{ selected + 1 }} · {{ focus.status }}</b
                >
                ·
                {{
                    focus.status === 'rejected'
                        ? 'Removed from plan'
                        : focus.valid
                          ? 'M' +
                            focus.from +
                            '–' +
                            focus.to +
                            ' · ' +
                            focus.objective
                          : 'Check months · showing saved dates'
                }}</template
            >
            <template v-else
                >Select a row, drag a schedule or tap either objective
                column.</template
            >
        </p>
        <p
            v-if="notice"
            class="text-sm font-semibold text-amber-900"
            role="alert"
        >
            {{ notice }}
        </p>
        <div
            v-if="active !== undefined && rows[active].status !== 'rejected'"
            class="mt-1 rounded-lg border border-teal-800/20 bg-teal-50 p-2"
        >
            <div class="flex flex-wrap items-center justify-between gap-1">
                <button
                    type="button"
                    class="rounded border border-teal-700 px-2 py-1 text-xs font-semibold"
                    @click="people = !people"
                >
                    {{ people ? 'Timeline' : 'Owners · RACI' }}
                </button>
                <div class="flex gap-1">
                    <button
                        v-for="objective in objectives"
                        :key="objective"
                        type="button"
                        class="cursor-pointer rounded border border-teal-700 px-2 py-1 text-xs font-semibold capitalize aria-pressed:bg-teal-800 aria-pressed:text-white"
                        :aria-pressed="rows[active].objective === objective"
                        @click="assign(active, objective)"
                    >
                        {{ objective }}
                    </button>
                </div>
            </div>
            <div v-if="people" class="mt-2 grid grid-cols-2 gap-2">
                <div
                    v-for="role in roles"
                    :key="role"
                    class="relative min-w-0 text-xs font-semibold text-teal-950"
                    @keydown.esc.stop="closeRoster(role)"
                    @focusout="
                        !($event.currentTarget as HTMLElement).contains(
                            $event.relatedTarget as Node | null,
                        ) && (menu = undefined)
                    "
                >
                    <label :for="'research-' + role"
                        >{{ role }} · {{ researchRoles[role] }}</label
                    >
                    <div
                        class="flex rounded border border-teal-700/30 bg-white"
                    >
                        <input
                            :id="'research-' + role"
                            maxlength="24"
                            :value="rows[active].owners?.[role] ?? ''"
                            :placeholder="
                                role === 'R' || role === 'A'
                                    ? leader
                                    : 'Optional'
                            "
                            class="min-w-0 flex-1 rounded-l px-2 text-base font-normal placeholder:text-slate-600"
                            @focus="menu = undefined"
                            @input="
                                emit('select', active, {
                                    owners: {
                                        ...rows[active].owners,
                                        [role]: (
                                            $event.target as HTMLInputElement
                                        ).value,
                                    },
                                })
                            "
                        />
                        <button
                            type="button"
                            :id="'team-' + role"
                            :aria-label="
                                'Choose ' + researchRoles[role] + ' from team'
                            "
                            :aria-expanded="menu === role"
                            class="size-10 rounded-r border-l border-teal-100 text-lg text-teal-800 hover:bg-teal-100 aria-expanded:bg-teal-800 aria-expanded:text-white"
                            @click="toggleRoster(role, $event)"
                        >
                            ⌄
                        </button>
                    </div>
                    <div
                        v-if="menu === role"
                        class="absolute z-30 max-h-[30dvh] w-52 max-w-[75vw] overflow-auto rounded-lg border border-teal-200 bg-white p-1 shadow-xl"
                        :class="[
                            role === 'A' || role === 'I' ? 'right-0' : 'left-0',
                            opensAbove ? 'bottom-full mb-1' : 'top-full mt-1',
                        ]"
                    >
                        <p class="px-2 py-1 text-xs text-teal-700">
                            Project team · {{ roster.length }} / 8
                        </p>
                        <button
                            v-for="name in roster"
                            :key="name"
                            type="button"
                            class="block min-h-10 w-full rounded px-2 text-left text-sm wrap-anywhere hover:bg-teal-50 focus:bg-teal-50 aria-pressed:bg-teal-100"
                            :aria-pressed="person(rows[active], role) === name"
                            @click="chooseMember(active, role, name)"
                        >
                            {{ name
                            }}<span
                                v-if="profile(name)"
                                class="block text-xs font-normal text-teal-800"
                                >{{ profile(name)?.code }}
                                {{ profile(name)?.role }}</span
                            >
                        </button>
                        <button
                            type="button"
                            class="min-h-10 w-full border-t border-teal-100 px-2 text-left text-teal-700"
                            @click="chooseMember(active, role, '')"
                        >
                            {{
                                role === 'A' || role === 'R'
                                    ? 'Use project leader'
                                    : 'Clear assignment'
                            }}
                        </button>
                    </div>
                </div>
                <p class="col-span-2 text-xs">
                    Choose from the team or type a new name and save. Blank R
                    and A default to {{ leader }}.
                </p>
            </div>
            <template v-else>
                <div
                    data-months
                    class="mt-1 grid cursor-ew-resize touch-none grid-cols-12 select-none"
                    @pointerdown="start($event, active, true)"
                    @pointermove="move"
                    @pointerup="finish"
                    @pointercancel="cancel"
                    @lostpointercapture="cancel"
                >
                    <span
                        v-for="month in months"
                        :key="month"
                        class="border border-teal-50 py-1 text-center text-xs tabular-nums"
                        :class="
                            painted[active].periods.includes(month)
                                ? 'bg-teal-800 font-bold text-white'
                                : 'bg-white text-teal-950'
                        "
                        >{{ month }}</span
                    >
                </div>
                <p class="mt-1 text-xs text-slate-700">
                    Drag an end to resize, the middle to move, or start outside
                    to redraw.
                </p>
            </template>
        </div>
    </aside>
</template>

<style scoped>
@media (max-height: 580px) {
    .live-sheet {
        position: static;
    }
}
</style>
