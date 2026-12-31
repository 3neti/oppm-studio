import { computed, nextTick, ref, watch } from 'vue';
import type { Ref } from 'vue';

type Task = {
    title: string;
    start_month: number;
    end_month: number;
    key_results: string[];
    completed_months: number[];
    completed_key_results: string[];
    tor_references: string[];
    raci: Record<string, string>;
    on_hold: boolean;
};

export type GridData = {
    rows: Task[];
    summary: {
        heading: string;
        automatic: string;
        commentary: string | null;
        note_warnings: string[];
        suggestion: string | null;
        manual_forecast: boolean;
        note: string;
        limit: number;
        status: string;
    }[];
    dashboard: {
        label: string;
        currency: boolean;
        currency_code?: string;
        current: number;
        target: number;
    }[];
    risks: {
        id: string;
        title: string;
        status: string;
        target_or_threshold: string;
        objective_impact: Record<string, string>;
        raci: Record<string, string>;
        summary: string | null;
        review_day: number | null;
        manual_forecast: boolean;
    }[];
    groups: { id: string; short_label: string; target: string }[];
    roles: { code: string; name: string }[];
    days: number;
    periodDays?: number;
    dates?: string[];
};

type Cell = { row: number; col: number };
const meanings: Record<string, string> = {
    R: 'Responsible',
    A: 'Accountable',
    'A/R': 'Accountable and responsible',
    'R/A': 'Responsible and accountable',
    C: 'Consulted',
    I: 'Informed',
};

// Coordinates match the approved A4 work plan in PDF points.
const top = 96.375;
const height = 214.5;
function columns(start: number, width: number, count: number) {
    return Array.from({ length: count }, (_, i) => ({
        x: start + (i * width) / count,
        w: width / count,
    }));
}

export function useGridInspection(
    data: GridData,
    sheet: Ref<SVGSVGElement | undefined>,
    viewport: Ref<HTMLElement | undefined>,
    editing: Ref<boolean>,
) {
    const taskCol = computed(() => data.groups.length);
    const dayStart = computed(() => taskCol.value + 1);
    const roleStart = computed(() => dayStart.value + data.days);
    const cols = computed(() => [
        ...columns(36.375, 57, taskCol.value),
        { x: 93.375, w: 257.25 },
        ...columns(350.625, 270, data.days),
        ...columns(620.625, 93.75, data.roles.length),
    ]);
    const pitch = computed(() => height / data.rows.length);
    const hover = ref<Cell>();
    const selected = ref<Cell>();
    const active = computed(() => selected.value ?? hover.value);
    const timelineColumn = computed(() =>
        active.value?.row === -4 ? cols.value[active.value.col] : undefined,
    );
    const headerActive = computed(() => active.value?.row === -3);
    const objectiveColumn = computed(() =>
        active.value?.row === -1 ? cols.value[active.value.col] : undefined,
    );
    const roleColumn = computed(() =>
        active.value?.row === -2 ? cols.value[active.value.col] : undefined,
    );
    const riskTop = 322.125;
    const riskPitch = 9.75;
    const riskIndex = computed(() =>
        active.value ? active.value.row - data.rows.length : -1,
    );
    const dashboardTop = 473.625;
    const dashboardPitch = (529 - dashboardTop) / 4;
    const dashboardIndex = computed(() => riskIndex.value - data.risks.length);
    const summaryIndex = computed(
        () => dashboardIndex.value - data.dashboard.length,
    );
    const summaryTop = 529.5;
    const summaryY = computed(() =>
        summaryIndex.value >= 0
            ? summaryTop + summaryIndex.value * riskPitch
            : undefined,
    );
    function selectSummary(index: number) {
        selected.value = {
            row:
                data.rows.length +
                data.risks.length +
                data.dashboard.length +
                index,
            col: taskCol.value,
        };
    }
    const dashboardY = computed(() =>
        dashboardIndex.value >= 0 && summaryIndex.value < 0
            ? dashboardTop + dashboardIndex.value * dashboardPitch
            : undefined,
    );
    const riskY = computed(() =>
        riskIndex.value >= 0 && dashboardIndex.value < 0
            ? riskTop + riskIndex.value * riskPitch
            : undefined,
    );
    const detail = computed(() => {
        if (!active.value || active.value.row < 0 || riskIndex.value >= 0) {
            return;
        }

        const { row, col } = active.value;
        const task = data.rows[row];
        const group = data.groups[col];
        const role = data.roles[col - roleStart.value];
        const day = col - dayStart.value + 1;
        const total = task.end_month - task.start_month + 1;
        const completed = task.completed_months.length;
        const windowLabel =
            total === 1
                ? ((data.periodDays ?? 1) > 1 ? 'Period ' : 'Day ') +
                  task.start_month
                : `${(data.periodDays ?? 1) > 1 ? 'Periods' : 'Days'} ${task.start_month}–${task.end_month}`;
        let heading = 'Task details';
        let description = task.tor_references.join(' · ');

        if (group) {
            heading = group.id + ' · ' + group.short_label;
            description =
                (task.completed_key_results.includes(group.id)
                    ? 'Contribution complete'
                    : task.key_results.includes(group.id)
                      ? 'Assigned'
                      : 'Unassigned') +
                ' · ' +
                group.target;
        } else if (role) {
            heading = role.code + ' · ' + role.name;
            description = meanings[task.raci[role.code]] ?? 'Unassigned';
        } else if (col !== taskCol.value) {
            heading =
                ((data.periodDays ?? 1) > 1 ? 'Period ' : 'Day ') +
                day +
                (data.dates?.[day - 1] ? ' · ' + data.dates[day - 1] : '');
            description = task.completed_months.includes(day)
                ? 'Period completed'
                : day < task.start_month || day > task.end_month
                  ? 'Outside schedule'
                  : task.on_hold
                    ? 'On hold'
                    : 'Scheduled';
        }

        const action =
            !task.on_hold && day >= task.start_month && day <= task.end_month
                ? {
                      kind: 'day',
                      start: task.start_month,
                      throughDone:
                          task.completed_months.filter(
                              (period) => period <= day,
                          ).length ===
                          day - task.start_month + 1,
                      marker: day,
                      done: task.completed_months.includes(day),
                  }
                : undefined;
        const owners = data.roles
            .filter((r) => task.raci[r.code]?.includes('A'))
            .map((r) => r.name);

        return {
            ...cols.value[col],
            y: top + pitch.value * row,
            row: row + 1,
            column: col !== taskCol.value,
            title: task.title,
            heading,
            description,
            action,
            assigned: group && task.key_results.includes(group.id),
            objectives: task.key_results.join(', '),
            finished: !task.on_hold && total === completed,
            windowLabel,
            total,
            completed,
            owner: owners.join(', ') || 'Unassigned',
        };
    });
    function hit(event: PointerEvent): Cell | undefined {
        const matrix = sheet.value?.getScreenCTM();

        if (!matrix) {
            return;
        }

        const { x, y } = new DOMPoint(
            event.clientX,
            event.clientY,
        ).matrixTransform(matrix.inverse());

        if (
            !editing.value &&
            (y < top ||
                (y >= 390.75 && y < 460.125) ||
                (x < 93.375 && y >= 390.75))
        ) {
            return;
        }

        if (x >= 93 && x < 715.5 && y >= 45.75 && y < 85.5) {
            return { row: -3, col: taskCol.value };
        }

        const row = Math.floor((y - top) / pitch.value);
        const col = cols.value.findIndex((c) => x >= c.x && x < c.x + c.w);

        if (
            col >= dayStart.value &&
            col < roleStart.value &&
            ((y >= 390.75 && y < 460.125) || (y >= 85.5 && y < top))
        ) {
            return { row: -4, col };
        }

        if (
            col >= roleStart.value &&
            ((y >= 390.75 && y < 460.125) || (y >= 310.875 && y < 322.125))
        ) {
            return { row: -2, col };
        }

        if (col >= 0 && col < taskCol.value && y >= 390.75 && y < 569.25) {
            return { row: -1, col };
        }

        if (
            x >= 93 &&
            x < 715.5 &&
            y >= summaryTop &&
            y < summaryTop + data.summary.length * riskPitch
        ) {
            return {
                row:
                    data.rows.length +
                    data.risks.length +
                    data.dashboard.length +
                    Math.floor((y - summaryTop) / riskPitch),
                col: taskCol.value,
            };
        }

        if (x >= 350.25 && x < 715.5 && y >= 460.125 && y < 529) {
            const index = Math.max(
                0,
                Math.min(
                    data.dashboard.length - 1,
                    Math.floor((y - dashboardTop) / dashboardPitch),
                ),
            );

            return {
                row: data.rows.length + data.risks.length + index,
                col: taskCol.value,
            };
        }

        const risk = Math.floor((y - riskTop) / riskPitch);

        if (col >= 0 && risk >= 0 && risk < data.risks.length) {
            return { row: data.rows.length + risk, col: taskCol.value };
        }

        if (row >= 0 && row < data.rows.length && col >= 0) {
            return { row, col };
        }
    }
    function inspect(event: PointerEvent) {
        if (event.pointerType === 'touch' || selected.value) {
            return;
        }

        const cell = hit(event);

        if (cell?.row !== hover.value?.row || cell?.col !== hover.value?.col) {
            hover.value = cell;
        }
    }
    function clear() {
        hover.value = undefined;
        selected.value = undefined;
    }
    function select(event: PointerEvent, canClose: () => boolean) {
        const cell = hit(event);
        const current = selected.value;
        const switchingDays =
            current?.row === -4 && cell?.row === -4 && cell.col !== current.col;

        if (!switchingDays && !canClose()) {
            return;
        }

        clear();

        if (cell && (cell.row !== current?.row || cell.col !== current?.col)) {
            selected.value = cell;
        }
    }
    const position = ref<{ left: string; top: string }>();
    function place() {
        const d = detail.value;
        const matrix = sheet.value?.getScreenCTM();
        const bounds = viewport.value?.getBoundingClientRect();
        position.value = undefined;

        if (!d || !matrix || !bounds) {
            return;
        }

        const anchor = new DOMPoint(
            d.x + d.w / 2,
            d.y + pitch.value / 2,
        ).matrixTransform(matrix);

        if (
            anchor.y < bounds.top ||
            anchor.y > bounds.bottom ||
            anchor.x < bounds.left ||
            anchor.x > bounds.right
        ) {
            return;
        }

        const w = Math.min(284, bounds.width - 24);
        const x = anchor.x + (d.column ? (d.w * matrix.a) / 2 : 0) + 14;
        const left = x + w < bounds.right - 8 ? x : anchor.x - w - 18;
        const y = anchor.y + (pitch.value * matrix.d) / 2 + 10;
        const cardHeight =
            selected.value && d.action ? 406 : d.assigned ? 296 : 230;
        const topEdge =
            y + cardHeight < bounds.bottom
                ? y
                : anchor.y - (pitch.value * matrix.d) / 2 - cardHeight;
        position.value = {
            left: Math.max(10, left) + 'px',
            top: Math.max(bounds.top + 4, topEdge) + 'px',
        };
    }
    watch([detail, selected], place, { flush: 'post' });
    function navigate(event: KeyboardEvent) {
        if (event.key === 'Escape') {
            clear();

            return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();

            if (selected.value) {
                clear();
            } else {
                selected.value = hover.value ?? { row: 0, col: dayStart.value };
            }

            return;
        }

        if (!selected.value || !event.key.startsWith('Arrow')) {
            return;
        }

        event.preventDefault();
        const { row, col } = selected.value;
        selected.value = {
            row: Math.min(
                data.rows.length +
                    data.risks.length +
                    data.dashboard.length +
                    data.summary.length -
                    1,
                Math.max(
                    0,
                    row +
                        Number(event.key === 'ArrowDown') -
                        Number(event.key === 'ArrowUp'),
                ),
            ),
            col: Math.min(
                cols.value.length - 1,
                Math.max(
                    0,
                    col +
                        Number(event.key === 'ArrowRight') -
                        Number(event.key === 'ArrowLeft'),
                ),
            ),
        };

        if (selected.value.row >= data.rows.length) {
            selected.value.col = taskCol.value;
        }

        nextTick(() =>
            sheet.value
                ?.querySelector('[data-cell]')
                ?.scrollIntoView({ block: 'nearest', inline: 'nearest' }),
        );
    }

    return {
        timelineColumn,
        dayStart,
        headerActive,
        roleColumn,
        roleStart,
        objectiveColumn,
        summaryIndex,
        summaryY,
        summaryTop,
        selectSummary,
        dashboardIndex,
        dashboardY,
        dashboardPitch,
        dashboardTop,
        riskY,
        riskPitch,
        riskTop,
        riskIndex,
        hover,
        selected,
        detail,
        position,
        place,
        navigate,
        select,
        inspect,
        clear,
        pitch,
        top,
        height,
    };
}
