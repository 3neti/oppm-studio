<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    Compass,
    GripVertical,
    Eye,
    PencilRuler,
    ListChecks,
    FileText,
    Focus,
    Maximize,
    Minus,
    Plus,
    Check,
    RotateCcw,
    Undo2,
    Redo2,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    onUnmounted,
    ref,
    watch,
} from 'vue';
import BoardDecisions from '@/components/BoardDecisions.vue';
import type { BoardDecision } from '@/components/BoardDecisions.vue';
import type { Report } from '@/components/ChildReport.vue';
import ChildReport from '@/components/ChildReport.vue';
import type { Escalation } from '@/components/CorrectiveAction.vue';
import DashboardInspector from '@/components/DashboardInspector.vue';
import EngineeringMonitor from '@/components/EngineeringMonitor.vue';
import ExecutionEvidence from '@/components/ExecutionEvidence.vue';
import ExecutionInspector from '@/components/ExecutionInspector.vue';
import type { ReviewDay, ReviewData } from '@/components/ExecutionMap.vue';
import ExecutionMap from '@/components/ExecutionMap.vue';
import ExecutionReview from '@/components/ExecutionReview.vue';
import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import ExecutiveScore from '@/components/ExecutiveScore.vue';
import GuestPrivacy from '@/components/GuestPrivacy.vue';
import HeaderInspector from '@/components/HeaderInspector.vue';
import LocalDraft from '@/components/LocalDraft.vue';
import ObjectiveInspector from '@/components/ObjectiveInspector.vue';
import PlanComparison from '@/components/PlanComparison.vue';
import type { ComparisonRow } from '@/components/PlanComparison.vue';
import PlanHealth from '@/components/PlanHealth.vue';
import PresentationTrends from '@/components/PresentationTrends.vue';
import RecoveryMarks from '@/components/RecoveryMarks.vue';
import type { Recovery } from '@/components/RecoveryPlan.vue';
import RecoveryPlan from '@/components/RecoveryPlan.vue';
import ResourcePlanner from '@/components/ResourcePlanner.vue';
import RiskInspector from '@/components/RiskInspector.vue';
import RolesInspector from '@/components/RolesInspector.vue';
import StudioAiReview from '@/components/StudioAiReview.vue';
import StudioAiUpdate from '@/components/StudioAiUpdate.vue';
import StudioPdf from '@/components/StudioPdf.vue';
import StudioStart from '@/components/StudioStart.vue';
import StudioYaml from '@/components/StudioYaml.vue';
import SummaryInspector from '@/components/SummaryInspector.vue';
import TaskCalendar from '@/components/TaskCalendar.vue';
import TaskInspector from '@/components/TaskInspector.vue';
import TimelineInspector from '@/components/TimelineInspector.vue';
import type { ReviewFinding } from '@/composables/aiReview';
import { boardBriefing } from '@/composables/boardBriefing';
import { boardFollowUp } from '@/composables/decisionRegister';
import {
    engineeringPlan,
    trackRecovery,
} from '@/composables/engineeringForecast';
import { executionGuide } from '@/composables/executionGuide';
import type { ExecutionMapping } from '@/composables/executionGuide';
import { presentationHistory } from '@/composables/executionTrends';
import { executiveChange } from '@/composables/executiveChange';
import { linkedBriefing } from '@/composables/linkedBriefing';
import { meetingReport } from '@/composables/meetingReport';
import { planHealth } from '@/composables/planHealth';
import type { HealthFinding } from '@/composables/planHealth';
import { recoveryBriefing } from '@/composables/recoveryBriefing';
import { recoverySheet } from '@/composables/recoverySheet';
import {
    resourceBriefing,
    resourceMarks,
} from '@/composables/resourceBriefing';
import type {
    ResourceBundle,
    ResourceHistory,
} from '@/composables/resourcePlan';
import { resourceStatus, validateHistory } from '@/composables/resourcePlan';
import { grid, regions, orderEvidence } from '@/composables/sheetGeometry';
import { useGridInspection } from '@/composables/useGridInspection';
import type { GridData } from '@/composables/useGridInspection';
import { readReports } from '@/lib/engineeringReports';
import { home, myProjects, openLocalProject } from '@/routes';
import {
    reorderObjective,
    reorderRole,
    reorderMetric,
    reorderForecast,
    reorderPeriod,
    reorderRisk,
    reorderTask,
    progress,
    reset,
    undo,
    redo,
} from '@/routes/studio';

type DraftStats = { tasks: number; complete: number; squares: number };
type Primitive = {
    tag: 'line' | 'rect' | 'text' | 'circle';
    attrs: Record<string, string | number>;
    text?: string;
};

const props = defineProps<
    GridData & {
        localProjects: boolean;
        linkedView: 'Paper' | 'Focus' | null;
        projectLink: {
            target: string;
            title: string;
            direction: 'child' | 'parent';
            row: number;
            task: string;
        } | null;
        localProject: {
            key: string;
            version: string;
            savedAt: string | null;
        } | null;
        recoveries: Recovery[];
        escalations: Escalation[];
        boardDecisions: BoardDecision[];
        weeklyReviews: WeeklyReview[];
        execution: ExecutionMapping | null;
        taskKeys: number[];
        executionMap: Record<
            ReviewDay,
            ReviewData & { elements: Primitive[] | null }
        > | null;
        paper: [number, number, number, number];
        project: string;
        startBlank: boolean;
        personalized: boolean;
        pdfName: string;
        calendarLabels: string[];
        milestones: string[];
        header: {
            project: string;
            milestones: string[];
            project_leader: string;
            day: number;
            objective: string;
        };
        elements: Primitive[];
        blankElements: Primitive[];
        tasks: number;
        capacity: number;
        objectiveCapacity: number;
        roleCapacity: number;
        periodCapacity: number;
        metricCapacity: number;
        forecastCapacity: number;
        hiddenForecasts: string[];
        measures: (GridData['dashboard'][number] & { hidden: boolean })[];
        availableObjective: string | null;
        riskCapacity: number;
        availableRisk: { id: string; slot: number; forecast: boolean } | null;
        objectives: number;
        edited: boolean;
        independent: boolean;
        starterYaml: string;
        autosaveFrom: string | null;
        snapshot: string | null;
        revision: string;
        currentStats: DraftStats;
        baselineStats: DraftStats;
        comparison: Record<string, ComparisonRow[]>;
        undoLabel: string | null;
        redoLabel: string | null;
    }
>();

const engineeringIdentity = computed(() =>
    JSON.stringify([
        props.project,
        props.header.project_leader,
        props.dates?.[0],
        props.localProject?.key,
    ]),
);
const engineeringVersion = ref(0);
function refreshReports() {
    engineeringVersion.value++;
}
onMounted(() => {
    refreshReports();
    window.addEventListener('storage', refreshReports);
    window.addEventListener('engineering-change', refreshReports);
});
onUnmounted(() => {
    window.removeEventListener('storage', refreshReports);
    window.removeEventListener('engineering-change', refreshReports);
});
const recoveryTracking = computed(() => {
    if (!engineeringVersion.value) {
        return null;
    }

    const allocation = engineeringPlan(props.rows);

    if (!allocation) {
        return null;
    }

    try {
        const reports = readReports(
            JSON.stringify([engineeringIdentity.value, allocation]),
        );

        return trackRecovery(reports);
    } catch {
        return null;
    }
});
const resourceOpen = ref(false);
const resourceError = ref('');
const resourceKey = computed(
    () =>
        'studio.engineering.v1.pool.' +
        JSON.stringify([
            engineeringIdentity.value,
            props.days,
            props.dates,
            props.rows.map((t) => [t.title, t.start_month, t.end_month]),
            props.roles,
        ]),
);
const resourceHistory = ref<ResourceHistory | null>(null);
function readPool() {
    try {
        const value = JSON.parse(
            localStorage.getItem(resourceKey.value) ?? 'null',
        );

        if (value) {
            validateHistory(value);
        }

        resourceHistory.value = value;
        resourceError.value = '';
    } catch {
        resourceHistory.value = null;
        resourceError.value =
            'Resource history unavailable. Check browser storage.';
    }
}
watch([resourceKey, engineeringVersion], () => {
    if (engineeringVersion.value) {
        readPool();
    }
});
function savePool(value: ResourceHistory | null) {
    try {
        if (
            JSON.stringify(resourceHistory.value) !==
            (localStorage.getItem(resourceKey.value) ?? 'null')
        ) {
            throw new Error();
        }

        if (value) {
            localStorage.setItem(resourceKey.value, JSON.stringify(value));
        } else {
            localStorage.removeItem(resourceKey.value);
        }

        readPool();
    } catch {
        resourceError.value =
            'Unable to save. Check browser storage and refresh before retrying.';
    }
}
function restoreResources(bundle: ResourceBundle) {
    const { plan } = bundle.history;
    const funding = bundle.history.approval?.funding;

    if (
        bundle.project !== props.project ||
        (funding &&
            [funding.responsible, funding.accountable].some(
                (code) => !props.roles.some((role) => role.code === code),
            )) ||
        plan.deadline !== props.days ||
        plan.tasks.some((t) => {
            const row = props.rows[t.index];

            return (
                !row ||
                row.title !== t.title ||
                row.start_month !== t.start ||
                row.end_month !== t.end ||
                !props.roles.some((r) => r.code === t.owner)
            );
        })
    ) {
        throw new Error(
            'Plan opened, but the resource project, tasks or owners did not match. No reports were replaced.',
        );
    }

    readPool();

    if (resourceError.value) {
        throw new Error(
            'Plan opened, but browser storage is unavailable. Keep your export.',
        );
    }

    if (
        resourceHistory.value &&
        JSON.stringify(resourceHistory.value) !==
            JSON.stringify(bundle.history) &&
        !window.confirm(
            'Replace the existing resource plan, reports and recovery for this project with the imported history?',
        )
    ) {
        throw new Error('Plan opened. Existing browser reports were retained.');
    }

    savePool(bundle.history);

    if (resourceError.value) {
        throw new Error(
            'Plan opened but resource history could not be saved. Keep the export and retry.',
        );
    }

    resourceOpen.value = true;
}
const poolStatus = computed(() =>
    resourceHistory.value ? resourceStatus(resourceHistory.value) : null,
);
const recoveryMarks = computed(() =>
    poolStatus.value && resourceHistory.value
        ? resourceMarks(
              resourceHistory.value,
              poolStatus.value,
              props.summary.length,
          )
        : recoverySheet(
              recoveryTracking.value,
              props.rows.length,
              props.summary.length,
          ),
);
const startDialog = ref<InstanceType<typeof StudioStart>>();
const yamlDialog = ref<InstanceType<typeof StudioYaml>>();
const localDialog = ref<InstanceType<typeof LocalDraft>>();
function openedPlan(edit = false) {
    startDialog.value?.close();
    closeInspector();
    switchMode(edit ? 'Edit Plan' : 'Update Progress');
    fit();
}
const workModes = [
    { name: 'Update Progress', icon: ListChecks },
    { name: 'Edit Plan', icon: PencilRuler },
    { name: 'Preview', icon: Eye },
] as const;
type WorkMode = (typeof workModes)[number]['name'];
const workMode = ref<WorkMode>(
    props.personalized ? 'Edit Plan' : 'Update Progress',
);
const mapButton = ref<HTMLButtonElement>();
const decisions = ref<InstanceType<typeof BoardDecisions>>();
const reviewing = ref(false);
const reviewPanel = ref<InstanceType<typeof ExecutionReview>>();
async function draftCommitment(value: { owner: string; action: string }) {
    startReview();
    await nextTick();
    reviewPanel.value?.propose(value);
}
function startReview() {
    presentationStop.value = null;
    mapDay.value = props.executionMap ? (props.header.day as ReviewDay) : 1;
    reviewing.value = true;
}
const configuring = ref(false);
const mapInspector = ref<InstanceType<typeof ExecutionInspector>>();
function editMap() {
    mapDay.value = props.executionMap ? (props.header.day as ReviewDay) : 1;
    configuring.value = true;
}
const mapOpen = ref(false);
const discipline = ref(0);
const baseGuide = computed(() =>
    props.executionMap ? null : executionGuide(props),
);
const mapDay = ref<ReviewDay>(1);
const presentationStop = ref<number | null>(null);
const weeklyNotes = computed(() =>
    boardBriefing(
        props,
        baseGuide.value,
        boardFollowUp(props.boardDecisions, props.weeklyReviews),
    ),
);
const recoveryBrief = computed(() =>
    baseGuide.value && resourceHistory.value && poolStatus.value
        ? resourceBriefing(
              baseGuide.value,
              resourceHistory.value,
              poolStatus.value,
              weeklyNotes.value,
          )
        : baseGuide.value && recoveryTracking.value
          ? recoveryBriefing(
                baseGuide.value,
                recoveryTracking.value,
                props.risks,
                weeklyNotes.value,
            )
          : null,
);
const guide = computed(() => recoveryBrief.value?.guide ?? baseGuide.value);
const boardNotes = computed(
    () => recoveryBrief.value?.notes ?? weeklyNotes.value,
);
const change = ref<ReturnType<typeof executiveChange> | null>(null);
const comparisonFailed = ref(false);
watch([mapOpen, () => props.revision], async ([open, revision], _, cleanup) => {
    change.value = null;
    comparisonFailed.value = false;
    const [start, end] = props.weeklyReviews.slice(-2);

    if (!open || !start?.snapshotOrigin || !end?.snapshotOrigin) {
        return;
    }

    const controller = new AbortController();
    cleanup(() => controller.abort());

    try {
        const data = await meetingReport(
            start.date,
            end.date,
            revision,
            controller.signal,
        );

        if (!controller.signal.aborted) {
            change.value = executiveChange(
                data,
                start.date,
                end.date,
                [start, end].some(
                    (review) => review.snapshotOrigin === 'Reconstructed',
                ),
            );
        }
    } catch {
        if (!controller.signal.aborted) {
            comparisonFailed.value = true;
        }
    }
});
const boardHistory = computed(() =>
    presentationHistory(props.weeklyReviews, props.dashboard, props.execution),
);
const showTrends = ref(false);
watch(presentationStop, (step) => {
    showTrends.value = step !== null && [0, 1, 2, 5].includes(step);
});
const visibleHistory = computed(() =>
    mapOpen.value && presentationStop.value !== null && showTrends.value
        ? boardHistory.value
        : null,
);
const visibleDay = computed(() =>
    presentationStop.value === null ? mapDay.value : 14,
);
const mapPreview = computed(() =>
    mapOpen.value ? props.executionMap?.[visibleDay.value]?.elements : null,
);
let previousMode: WorkMode = 'Preview';
const mapPanel = ref<InstanceType<typeof ExecutionMap>>();
function openScoreboard() {
    if (!mapOpen.value) {
        toggleMap();
    }

    if (mapOpen.value) {
        discipline.value = 2;
        mapPanel.value?.showScores();
        nextTick(() =>
            document
                .querySelector<HTMLButtonElement>(
                    '#execution-map [aria-label="Scoreboard view"] button',
                )
                ?.focus(),
        );
    }
}
function toggleMap() {
    resourceOpen.value = false;

    if (reviewPanel.value && !reviewPanel.value.canClose()) {
        return;
    }

    if (mapInspector.value && !mapInspector.value.canClose()) {
        return;
    }

    reviewing.value = false;
    configuring.value = false;

    if (mapOpen.value) {
        mapOpen.value = false;
        switchMode(previousMode);
        mapButton.value?.focus();

        return;
    }

    previousMode = workMode.value;
    switchMode('Preview');

    if (workMode.value === 'Preview') {
        mapDay.value = props.executionMap ? (props.header.day as ReviewDay) : 1;
        presentationStop.value = null;
        discipline.value = 0;
        mapOpen.value = true;
        nextTick(() =>
            document
                .querySelector<HTMLButtonElement>(
                    '#execution-map [aria-pressed="true"]',
                )
                ?.focus({ preventScroll: true }),
        );
    }
}
const editing = computed(() => workMode.value === 'Edit Plan');
const preview = computed(() => workMode.value === 'Preview');
const updating = computed(() => workMode.value === 'Update Progress');
function switchMode(mode: WorkMode) {
    if (
        mode === workMode.value ||
        saving.value ||
        moving.value ||
        (reviewPanel.value && !reviewPanel.value.canClose()) ||
        (mapInspector.value && !mapInspector.value.canClose()) ||
        (inspector.value && !inspector.value.canClose())
    ) {
        return;
    }

    clear();
    movedRow.value = undefined;
    movedColumn.value = undefined;
    pointer = undefined;
    message.value = '';
    reviewing.value = false;
    configuring.value = false;
    mapOpen.value = false;
    workMode.value = mode;
}
const saving = ref(false);
const message = ref('');
function visitDraft(
    operation:
        | 'toggle'
        | 'through'
        | 'entire'
        | 'reset'
        | 'undo'
        | 'redo' = 'toggle',
    calendar?: { row: number; period: number },
) {
    const resetDraft = operation === 'reset';

    const history = operation === 'undo' || operation === 'redo';

    if (
        preview.value ||
        (!resetDraft && !history && !updating.value) ||
        inspecting.value ||
        moving.value ||
        saving.value ||
        (operation === 'undo' && !props.undoLabel) ||
        (operation === 'redo' && !props.redoLabel)
    ) {
        return;
    }

    const task = calendar ? props.rows[calendar.row] : undefined;

    if (
        calendar &&
        (!task ||
            task.on_hold ||
            calendar.period < task.start_month ||
            calendar.period > task.end_month)
    ) {
        return;
    }

    const cell =
        calendar && task
            ? {
                  row: calendar.row + 1,
                  action: {
                      kind: 'day',
                      marker: calendar.period,
                      done: task.completed_months.includes(calendar.period),
                  },
              }
            : detail.value;
    const action = cell?.action;

    if (resetDraft) {
        if (
            !window.confirm(
                props.localProject
                    ? 'Reset this project to its original local copy? This replaces its saved edits and clears undo history.'
                    : 'Reset this session to its starting plan? Your saved browser copy will remain available.',
            )
        ) {
            return;
        }
    } else if (!history && (!action || (!selected.value && !calendar))) {
        return;
    }

    const keyboardAction =
        viewport.value?.contains(document.activeElement) &&
        document.activeElement?.matches(':focus-visible');
    message.value = '';
    saving.value = true;
    const route = history
        ? operation === 'undo'
            ? undo()
            : redo()
        : resetDraft
          ? reset()
          : progress();
    movedRow.value = undefined;
    movedColumn.value = undefined;
    const previousCount = props.tasks;
    const previousTask = selected.value
        ? props.rows[selected.value.row]?.title
        : undefined;
    router.visit(route, {
        data:
            resetDraft || history
                ? {}
                : {
                      task: cell!.row,
                      kind: action!.kind,
                      marker: action!.marker,
                      complete: operation !== 'toggle' || !action!.done,
                      ...(operation !== 'toggle' ? { scope: operation } : {}),
                  },
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            if (
                resetDraft ||
                previousCount !== props.tasks ||
                (history &&
                    selected.value &&
                    previousTask !== props.rows[selected.value.row]?.title)
            ) {
                clear();
            }
        },
        onError: (errors) => {
            message.value =
                Object.values(errors)[0] || 'Could not save progress.';
        },
        onFinish: () => {
            saving.value = false;

            if (keyboardAction && document.activeElement === document.body) {
                viewport.value?.focus({ preventScroll: true });
            }
        },
    });
}

function historyShortcut(event: KeyboardEvent) {
    if (preview.value) {
        return;
    }

    if (event.key === 'Escape' && moving.value) {
        moving.value = undefined;

        return;
    }

    if (
        !(event.ctrlKey || event.metaKey) ||
        event.altKey ||
        (event.target instanceof HTMLElement &&
            event.target.closest('input, textarea, select, [contenteditable]'))
    ) {
        return;
    }

    const key = event.key.toLowerCase();

    if (key !== 'z' && key !== 'y') {
        return;
    }

    event.preventDefault();

    if (!event.repeat) {
        visitDraft(event.shiftKey || key === 'y' ? 'redo' : 'undo');
    }
}
const modes = [
    { name: 'Paper', icon: FileText },
    { name: 'Focus', icon: Focus },
] as const;
const focus = ref(false);
const viewport = ref<HTMLElement>();
const sheet = ref<SVGSVGElement>();
const {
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
} = useGridInspection(props, sheet, viewport, editing);
const inspector =
    ref<
        InstanceType<
            | typeof TimelineInspector
            | typeof HeaderInspector
            | typeof RolesInspector
            | typeof ObjectiveInspector
            | typeof TaskInspector
            | typeof RiskInspector
            | typeof DashboardInspector
            | typeof SummaryInspector
        >
    >();
const inspecting = computed(
    () =>
        (selected.value?.row ?? 0) < 0 ||
        (selected.value?.col === props.groups.length &&
            (editing.value || selected.value.row >= props.tasks)),
);
watch(
    [
        () => props.risks.length,
        () => props.groups.length,
        () => props.roles.length,
        () => props.dashboard.length,
        () => props.summary.length,
        () => props.days,
    ],
    () => {
        clear();
    },
);
const aiFindings = ref<ReviewFinding[] | null>(null);
watch(
    () => props.revision,
    () => {
        if (
            !configuring.value &&
            !reviewing.value &&
            !decisions.value?.isOpen()
        ) {
            mapOpen.value = false;
        }

        aiFindings.value = null;
    },
);
const health = computed(() => planHealth(props));
const healthButton = ref<HTMLButtonElement>();
const healthOpen = computed(() => selected.value?.row === -9);
function toggleHealth() {
    if (healthOpen.value) {
        closeInspector();

        return;
    }

    if (inspector.value && !inspector.value.canClose()) {
        return;
    }

    clear();
    selected.value = { row: -9, col: props.groups.length };
}
function reviewFinding(item: HealthFinding | ReviewFinding, urgent: boolean) {
    switchMode(urgent ? 'Update Progress' : 'Edit Plan');

    if (item.kind === 'metric') {
        selected.value = {
            row: props.tasks + props.risks.length + item.index,
            col: props.groups.length,
        };

        return;
    }

    if (item.kind === 'forecast') {
        selectSummary(item.index);

        return;
    }

    if (item.kind === 'objective') {
        selected.value = { row: -1, col: item.index };

        return;
    }

    selected.value = {
        row: item.index + (item.kind === 'risk' ? props.tasks : 0),
        col: props.groups.length,
    };
}
const jumpPanel = ref<HTMLElement>();
const destinations = computed(() => [
    ...props.rows.map((task, i) => 'Task ' + (i + 1) + ' · ' + task.title),
    ...props.risks.map((risk) => 'Risk ' + risk.id + ' · ' + risk.title),
    ...props.dashboard.map((metric) => 'Dashboard · ' + metric.label),
    ...props.summary.map((entry) => 'Forecast · ' + entry.heading),
]);
function jumpTo(row: number) {
    jumpPanel.value?.hidePopover();
    viewport.value?.focus({ preventScroll: true });
    const task = props.rows[row];
    selected.value = {
        row,
        col:
            task && updating.value
                ? dayStart.value + task.start_month - 1
                : props.groups.length,
    };

    if (task && updating.value) {
        nextTick(() =>
            sheet.value
                ?.querySelector('[data-cell]')
                ?.scrollIntoView({ block: 'nearest', inline: 'nearest' }),
        );
    }
}
function closeInspector() {
    const target = healthOpen.value ? healthButton.value : viewport.value;
    clear();
    target?.focus({ preventScroll: true });
}
function escapeSelection() {
    if (recoveryOpen.value) {
        toggleRecovery();

        return;
    }

    if (childOpen.value) {
        toggleChild();

        return;
    }

    if (mapOpen.value) {
        toggleMap();

        return;
    }

    movedRow.value = undefined;
    movedColumn.value = undefined;
    moving.value = undefined;

    if (healthOpen.value) {
        closeInspector();
    } else if (inspector.value) {
        inspector.value.close();
    } else {
        clear();
    }
}
function openInspector() {
    if (detail.value) {
        selected.value = {
            row: detail.value.row - 1,
            col: props.groups.length,
        };
    }
}
const available = ref({ width: 0, height: 0 });
const zoom = ref(1);

// End below the grid border at 569.25 pt, before the page footer.

const box = computed(() => (focus.value ? grid : props.paper));
const width = computed(() => {
    const { width: w, height: h } = available.value;
    const margin = w < 640 ? 20 : 48;
    const fit = focus.value
        ? w
        : Math.min(
              w - margin,
              ((h - margin) * props.paper[2]) / props.paper[3],
          );

    return Math.max(1, fit * zoom.value);
});
watch(
    [width, box, available],
    () => {
        hover.value = undefined;
        place();
    },
    { flush: 'post' },
);
const recoveryOpen = ref(false);
function toggleRecovery() {
    clear();
    childOpen.value = false;
    recoveryOpen.value = !recoveryOpen.value;
}
const childOpen = ref(false);
const reportSnapshot = ref<Report | null>(null);
const linkedNotes = computed(() =>
    reportSnapshot.value &&
    reportSnapshot.value.revision === props.revision &&
    props.projectLink?.direction === 'child'
        ? linkedBriefing(reportSnapshot.value, props.projectLink.title, props)
        : null,
);
const childFlags = ref<number | null>(null);
watch(
    () => [props.revision, props.projectLink?.target],
    () => {
        childFlags.value = null;
    },
);
const childButton = ref<HTMLButtonElement>();
watch([mapOpen, inspecting], () => {
    recoveryOpen.value = false;
    childOpen.value = false;
});
function toggleChild() {
    recoveryOpen.value = false;

    if (childOpen.value) {
        childOpen.value = false;
        childButton.value?.focus();

        return;
    }

    clear();
    childOpen.value = true;
}
const switchingProject = ref(false);
const linkError = ref('');
function followProject() {
    const link = props.projectLink;

    if (
        !link ||
        switchingProject.value ||
        saving.value ||
        inspecting.value ||
        moving.value ||
        configuring.value ||
        (reviewPanel.value && !reviewPanel.value.canClose())
    ) {
        return;
    }

    rememberView();
    switchingProject.value = true;
    linkError.value = '';
    router.post(
        openLocalProject.url(link.target),
        {
            revision: props.revision,
            replace: true,
            linkedView: focus.value ? 'Focus' : 'Paper',
        },
        {
            preserveState: (page) =>
                Boolean(Object.keys(page.props.errors ?? {}).length),
            replace: true,
            onError: (errors) => {
                linkError.value = String(
                    errors.plan ?? 'Unable to open the linked project.',
                );
            },
            onFinish: () => {
                switchingProject.value = false;
            },
        },
    );
}
function rememberView() {
    if (!props.localProject) {
        return;
    }

    try {
        localStorage.setItem(
            'studio.view.' + props.localProject.key,
            JSON.stringify({
                focus: focus.value,
                zoom: zoom.value,
                mode: mapOpen.value ? previousMode : workMode.value,
                x: viewport.value?.scrollLeft,
                y: viewport.value?.scrollTop,
                map: mapOpen.value,
                discipline: discipline.value,
                stop: presentationStop.value,
                trends: showTrends.value,
                review: reviewing.value,
                reviewIndex: reviewPanel.value?.index,
                reviewTrends: reviewPanel.value?.trends,
            }),
        );
    } catch {
        // Browser storage can be disabled independently of local project saves.
    }
}
watch(
    [
        focus,
        zoom,
        workMode,
        mapOpen,
        discipline,
        presentationStop,
        showTrends,
        reviewing,
        () => reviewPanel.value?.index,
        () => reviewPanel.value?.trends,
    ],
    rememberView,
    { flush: 'post' },
);
function restoreView() {
    if (!props.localProject || props.startBlank) {
        return;
    }

    try {
        const view = JSON.parse(
            localStorage.getItem('studio.view.' + props.localProject.key) ??
                'null',
        );

        if (!view) {
            return;
        }

        focus.value = view.focus === true;

        if (Number.isFinite(view.zoom)) {
            zoom.value = Math.max(0.5, Math.min(5, view.zoom));
        }

        if (workModes.some((m) => m.name === view.mode)) {
            workMode.value = view.mode;
        }

        if (view.map === true) {
            toggleMap();

            if ([0, 1, 2, 3].includes(view.discipline)) {
                discipline.value = view.discipline;
            }

            if ([0, 1, 2, 3, 4, 5, 6].includes(view.stop)) {
                presentationStop.value = view.stop;
            }

            reviewing.value = view.review === true;
            nextTick(() => {
                showTrends.value = view.trends === true;

                if (reviewPanel.value) {
                    if (
                        Number.isInteger(view.reviewIndex) &&
                        view.reviewIndex >= 0 &&
                        view.reviewIndex <= props.weeklyReviews.length
                    ) {
                        reviewPanel.value.index = view.reviewIndex;
                    }

                    reviewPanel.value.trends = view.reviewTrends === true;
                }
            });
        }

        requestAnimationFrame(() =>
            requestAnimationFrame(() =>
                viewport.value?.scrollTo(view.x || 0, view.y || 0),
            ),
        );
    } catch {
        // Ignore an invalid view preference and open the saved plan.
    }
}
let removeProjectHeader: (() => void) | undefined;

let observer: ResizeObserver | undefined;
onMounted(() => {
    window.addEventListener('keydown', historyShortcut);
    observer = new ResizeObserver(([entry]) => {
        available.value = entry.contentRect;
    });
    observer.observe(viewport.value!);
    removeProjectHeader = router.on('before', (event) => {
        const project = props.localProject;

        if (
            project &&
            event.detail.visit.method !== 'get' &&
            event.detail.visit.url.origin === location.origin
        ) {
            event.detail.visit.headers['X-Studio-Project'] =
                project.key + ':' + project.version;
        }
    });
    window.addEventListener('pagehide', rememberView);

    if (props.linkedView) {
        fit(props.linkedView === 'Focus');
    } else {
        restoreView();
    }

    const requested = Number(
        new URLSearchParams(window.location.search).get('mapDay'),
    );

    if (
        props.executionMap &&
        (requested === 1 || requested === 14 || requested === 21)
    ) {
        toggleMap();
        mapDay.value = requested;
    }
});
onBeforeUnmount(() => {
    rememberView();
    removeProjectHeader?.();
    window.removeEventListener('pagehide', rememberView);
});
onUnmounted(() => {
    observer?.disconnect();
    window.removeEventListener('keydown', historyShortcut);
});

function fit(useFocus = focus.value) {
    focus.value = useFocus;
    zoom.value = 1;
    viewport.value?.scrollTo(0, 0);
}
async function scale(step: number) {
    const el = viewport.value!;
    const x = (el.scrollLeft + el.clientWidth / 2) / el.scrollWidth;
    const y = (el.scrollTop + el.clientHeight / 2) / el.scrollHeight;
    zoom.value = Math.min(5, Math.max(0.5, zoom.value + step));
    await nextTick();
    el.scrollTo(
        el.scrollWidth * x - el.clientWidth / 2,
        el.scrollHeight * y - el.clientHeight / 2,
    );
}
const drag = ref<{
    x: number;
    y: number;
    left: number;
    top: number;
    moved: boolean;
}>();
const moving = ref<{
    column: boolean;
    startX: number;
    startY: number;
    dragged: boolean;
    from: number;
    to: number;
    pointer: number;
    x: number;
    y: number;
}>();
const movedRow = ref<number>();
const movedColumn = ref<number>();
const columnHandles = computed(() => [
    ...props.groups.map((group, index) => ({
        kind: 'objective',
        url: reorderObjective.url(),
        label: group.id,
        title: group.short_label,
        index,
        offset: 0,
        count: props.groups.length,
        left: 36.375,
        width: 57 / props.groups.length,
        bottom: 569.25,
        selection: { row: -1, col: index },
    })),
    ...props.milestones.map((label, index) => ({
        kind: 'period',
        url: reorderPeriod.url(),
        label: ((props.periodDays ?? 1) > 1 ? 'Period ' : 'Day ') + (index + 1),
        title: label || 'Timeline period',
        index,
        offset: props.groups.length,
        count: props.days,
        left: 350.625,
        width: 270 / props.days,
        bottom: 460.125,
        selection: { row: -4, col: dayStart.value + index },
    })),
    ...props.roles.map((role, index) => ({
        kind: 'role',
        url: reorderRole.url(),
        label: role.code,
        title: role.name,
        index,
        offset: props.groups.length + props.days,
        count: props.roles.length,
        left: 620.625,
        width: 93.75 / props.roles.length,
        bottom: 460.125,
        selection: { row: -2, col: roleStart.value + index },
    })),
]);
const highlightedColumn = computed(
    () =>
        columnHandles.value[
            moving.value?.column ? moving.value.from : (movedColumn.value ?? -1)
        ],
);
const dropX = computed(() => {
    const move = moving.value;

    if (move?.column && move.from !== move.to) {
        const target = columnHandles.value[move.to];

        return (
            target.left +
            target.width * (target.index + Number(move.to > move.from))
        );
    }

    return undefined;
});

// Store review evidence, using the same PDF-point geometry as grid inspection.
const highlights = computed(() => {
    const day = visibleDay.value;
    const { task, metric, risk, summary } = regions(pitch.value);

    if (reviewing.value) {
        return props.dashboard.map((_, i) => metric(i));
    }

    const editor = mapInspector.value;

    if (editor) {
        if (editor.tab === 'Decision') {
            return props.summary.map((_, i) => summary(i));
        }

        const boxes = props.dashboard.flatMap((m, i) =>
            editor.selected.includes(m.label) ? [metric(i)] : [],
        );

        if (
            editor.tab === 'Checkpoints' &&
            editor.period > 0 &&
            editor.period <= props.days
        ) {
            boxes.push([
                350.625 + ((editor.period - 1) * 270) / props.days,
                top,
                270 / props.days,
                214.5,
            ]);
        }

        const index = props.taskKeys.indexOf(editor.task - 1);

        if (editor.tab === 'Leads' && index >= 0) {
            boxes.push(task(index + 1));
        }

        if (editor.tab === 'WIG') {
            boxes.push([93.375, 65, 621, 20]);
        }

        return boxes;
    }

    if (guide.value) {
        const stop =
            presentationStop.value === null
                ? guide.value.lessons[discipline.value]
                : guide.value.stops[presentationStop.value];

        const boxes = stop.regions.map(({ kind, index }) =>
            kind === 'header'
                ? [93.375, 65, 621, 20]
                : kind === 'task'
                  ? task(index + 1)
                  : { risk, metric, summary }[kind](index),
        );

        if (recoveryTracking.value && recoveryBrief.value) {
            const step =
                presentationStop.value ?? [0, 2, 1, 5][discipline.value];

            if (step === 1) {
                boxes.push([265, 462, 83, 16]);
            }

            if (step === 6 && props.summary.length < 4) {
                boxes.push(summary(3));
            }
        }

        return boxes;
    }

    if (presentationStop.value !== null) {
        return orderEvidence(presentationStop.value, pitch.value);
    }

    return [
        [[93.375, 65, 621, 20], metric(2)],
        [task(9), ...(day === 1 ? [] : [task(12)]), metric(1), summary(1)],
        [
            metric(0, 3),
            summary(0),
            ...(day === 21 ? [summary(3)] : day === 1 ? [summary(2)] : []),
        ],
        [
            day === 1 ? task(10, 2) : day === 14 ? task(12, 2) : task(14),
            risk(day === 1 ? 2 : day === 14 ? 0 : 1),
            summary(2),
        ],
    ][discipline.value];
});
watch(
    [mapOpen, visibleDay, discipline, presentationStop, focus, width],
    async () => {
        if (!mapOpen.value) {
            return;
        }

        await nextTick();
        const target = sheet.value?.querySelector('[data-evidence-group]');
        target?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    },
    { flush: 'post' },
);

const handles = computed(() => [
    ...props.rows.map((task, i) => ({
        left: 36,
        grip: 93.4,
        gripWidth: 14,
        url: reorderTask.url(),
        label: 'Task ' + (i + 1),
        title: task.title,
        y: top + i * pitch.value,
        h: pitch.value,
        offset: 0,
        count: props.tasks,
    })),
    ...props.risks.map((risk, i) => ({
        left: 36,
        grip: 93.4,
        gripWidth: 14,
        url: reorderRisk.url(),
        label: 'Risk ' + risk.id,
        title: risk.title,
        y: riskTop + i * riskPitch,
        h: riskPitch,
        offset: props.tasks,
        count: props.risks.length,
    })),
    ...props.dashboard.map((metric, i) => ({
        left: 350.25,
        grip: 350.25,
        gripWidth: 81,
        url: reorderMetric.url(),
        label: 'Metric ' + (i + 1),
        title: metric.label,
        y: dashboardTop + i * dashboardPitch,
        h: dashboardPitch,
        offset: props.tasks + props.risks.length,
        count: props.dashboard.length,
    })),
    ...props.summary.map((entry, i) => ({
        left: 93.375,
        grip: 93.375,
        gripWidth: 58,
        url: reorderForecast.url(),
        label: 'Forecast ' + (i + 1),
        title: entry.heading,
        y: summaryTop + i * riskPitch,
        h: riskPitch,
        offset: props.tasks + props.risks.length + props.dashboard.length,
        count: props.summary.length,
    })),
]);
const highlightedHandle = computed(
    () => handles.value[moving.value?.from ?? movedRow.value ?? -1],
);
const dropY = computed(() => {
    const move = moving.value;

    if (!move || move.column || move.to === move.from) {
        return;
    }

    const target = handles.value[move.to];

    return target.y + (move.to > move.from ? target.h : 0);
});
function startMove(event: PointerEvent, from: number, column = false) {
    if (
        !event.isPrimary ||
        event.button !== 0 ||
        saving.value ||
        inspecting.value
    ) {
        return;
    }

    clear();
    movedRow.value = undefined;
    movedColumn.value = undefined;
    viewport.value!.setPointerCapture(event.pointerId);
    moving.value = {
        column,
        startX: event.clientX,
        startY: event.clientY,
        dragged: false,
        from,
        to: from,
        pointer: event.pointerId,
        x: event.clientX,
        y: event.clientY,
    };
}
function trackMove(event: PointerEvent) {
    const move = moving.value;
    const matrix = sheet.value?.getScreenCTM();

    if (!move || move.pointer !== event.pointerId || !matrix) {
        return;
    }

    const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(
        matrix.inverse(),
    );
    move.x = event.clientX;
    move.y = event.clientY;

    move.dragged ||= Math.hypot(move.x - move.startX, move.y - move.startY) > 4;

    if (move.column) {
        const { left, width, count, bottom, offset } =
            columnHandles.value[move.from];
        const target = Math.floor((point.x - left) / width);
        move.to =
            move.dragged &&
            target >= 0 &&
            target < count &&
            point.y >= top &&
            point.y <= bottom
                ? offset + target
                : move.from;

        return;
    }

    const { offset, h, count } = handles.value[move.from];
    const index = Math.floor((point.y - handles.value[offset].y) / h);
    move.to =
        !move.dragged ||
        point.x < handles.value[move.from].left ||
        point.x > 715.5 ||
        index < 0 ||
        index >= count
            ? move.from
            : offset + index;
}
function moveItem(from: number, to: number, column = false) {
    const { offset, count } = column
        ? columnHandles.value[from]
        : handles.value[from];

    if (
        from === to ||
        to < offset ||
        to >= offset + count ||
        saving.value ||
        inspecting.value
    ) {
        return;
    }

    clear();
    saving.value = true;
    message.value = '';
    router.patch(
        column ? columnHandles.value[from].url : handles.value[from].url,
        { from: from - offset + 1, to: to - offset + 1 },
        {
            preserveScroll: true,
            onSuccess: () => {
                clear();

                if (column) {
                    movedColumn.value = to;
                } else {
                    movedRow.value = to;
                }
            },
            onError: (errors) => {
                message.value =
                    Object.values(errors)[0] || 'Could not move this item.';
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}
function keyboardMove(event: KeyboardEvent, index: number, column = false) {
    if (event.key === 'Escape') {
        escapeSelection();

        return;
    }

    if (saving.value || moving.value) {
        return;
    }

    const keys = column
        ? ['ArrowLeft', 'ArrowRight']
        : ['ArrowUp', 'ArrowDown'];

    if (event.altKey && keys.includes(event.key)) {
        event.preventDefault();
        const to = index + (event.key === keys[0] ? -1 : 1);

        const { offset, count } = column
            ? columnHandles.value[index]
            : handles.value[index];

        if (to >= offset && to < offset + count) {
            moveItem(index, to, column);
            sheet.value
                ?.querySelector<SVGElement>(
                    (column ? '[data-column-handle="' : '[data-handle="') +
                        to +
                        '"]',
                )
                ?.focus();
        }
    } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        selected.value = column
            ? columnHandles.value[index].selection
            : { row: index, col: props.groups.length };
    }
}
function startPan(event: PointerEvent) {
    if (event.button !== 0 || !event.isPrimary) {
        return;
    }

    movedRow.value = undefined;
    movedColumn.value = undefined;
    const el = viewport.value!;
    el.setPointerCapture(event.pointerId);
    drag.value = {
        x: event.clientX,
        y: event.clientY,
        left: el.scrollLeft,
        top: el.scrollTop,
        moved: false,
    };
}
let pointer: PointerEvent | undefined;
function pan(event: PointerEvent) {
    if (moving.value) {
        trackMove(event);

        return;
    }

    const start = drag.value;

    if (!start) {
        if (!preview.value) {
            pointer = event;
            inspect(event);
        }

        return;
    }

    const dx = event.clientX - start.x;
    const dy = event.clientY - start.y;

    if (Math.hypot(dx, dy) > 4) {
        start.moved = true;
        hover.value = undefined;
    }

    if (start.moved && event.pointerType !== 'touch') {
        viewport.value?.scrollTo(start.left - dx, start.top - dy);
    }
}
function endPan(event: PointerEvent) {
    if (moving.value?.pointer === event.pointerId) {
        trackMove(event);
        const { from, to, column, dragged } = moving.value;
        moving.value = undefined;

        if (column && !dragged) {
            selected.value = columnHandles.value[from].selection;
        } else if (
            !column &&
            !dragged &&
            from >= props.tasks + props.risks.length
        ) {
            selected.value = { row: from, col: props.groups.length };
        } else {
            moveItem(from, to, column);
        }

        return;
    }

    if (event.isPrimary && drag.value && !drag.value.moved) {
        if (!saving.value && !preview.value) {
            select(event, () => inspector.value?.canClose() ?? true);
        }
    }

    drag.value = undefined;
}
function onScroll() {
    if (hover.value && pointer && !drag.value) {
        inspect(pointer);
    }

    place();
}
</script>
<template>
    <main
        @keydown.esc="escapeSelection"
        class="flex h-dvh flex-col bg-white text-[13px] text-slate-800"
    >
        <Head :title="project" />
        <header
            class="flex min-h-15 flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-2 sm:gap-4 sm:px-6"
        >
            <Link
                :href="home()"
                title="Browse examples"
                :aria-disabled="inspecting || saving || !!moving"
                @click.capture="
                    if (inspecting || saving || moving) $event.preventDefault();
                "
                class="flex items-center gap-2.5 text-base font-semibold tracking-tight"
            >
                <svg
                    width="30"
                    height="30"
                    viewBox="0 0 30 30"
                    aria-hidden="true"
                >
                    <rect width="30" height="30" rx="8" fill="#096758" />
                    <path
                        d="M7 8h16v14H7z M7 13h16 M13 13v9 M13 13l10 9 M13 22l10-9"
                        stroke="white"
                        stroke-width="1.45"
                        fill="none"
                    />
                </svg>
                OPPM Studio
            </Link>
            <Link
                v-if="
                    localProjects &&
                    !configuring &&
                    !inspecting &&
                    !saving &&
                    !moving
                "
                :href="myProjects()"
                @click.capture="
                    if (reviewPanel && !reviewPanel.canClose())
                        $event.preventDefault();
                "
                class="font-semibold text-teal-800 hover:underline"
                >My Projects</Link
            >
            <StudioStart
                v-if="!preview"
                ref="startDialog"
                :start-blank="startBlank"
                :edited="edited || !!redoLabel"
                :disabled="saving || inspecting || !!moving"
                :starter="starterYaml"
                :focus="focus"
                :grid="grid"
                :paper="paper"
                :elements="blankElements"
                :capacity="capacity"
                :period-capacity="periodCapacity"
                :forecast-capacity="forecastCapacity"
                :risk-capacity="riskCapacity"
                :role-capacity="roleCapacity"
                :objective-capacity="objectiveCapacity"
                @view="fit"
                @created="openedPlan"
                @yaml="yamlDialog?.open($event)"
                @local="localDialog?.open()"
            />
            <button
                type="button"
                v-if="editing"
                aria-label="Edit project header"
                :disabled="saving"
                class="hidden truncate border-l border-slate-200 pl-4 font-medium text-slate-600 hover:text-teal-800 md:block"
                @click="
                    (!inspector || inspector.canClose()) &&
                    (selected = { row: -3, col: groups.length })
                "
            >
                {{ project }}
            </button>
            <span
                v-else
                class="hidden min-w-0 truncate border-l border-slate-200 pl-4 font-medium text-slate-600 lg:block"
                >{{ project }}</span
            >
            <div
                role="group"
                aria-label="Working mode"
                class="order-last mx-auto flex shrink-0 rounded-lg bg-slate-100 p-1 text-xs sm:order-none sm:mr-0"
            >
                <button
                    v-for="mode in workModes"
                    :key="mode.name"
                    :aria-pressed="workMode === mode.name"
                    :disabled="saving || !!moving"
                    @click="switchMode(mode.name)"
                >
                    <component
                        :is="mode.icon"
                        :size="15"
                        class="hidden sm:block"
                    />{{ mode.name }}
                </button>
            </div>
            <button
                v-if="!preview && !engineeringPlan(rows)"
                type="button"
                :disabled="inspecting || saving"
                :aria-pressed="resourceOpen"
                class="shrink-0 rounded border border-teal-700 px-3 py-2 text-xs font-semibold text-teal-900"
                @click="resourceOpen = !resourceOpen"
            >
                Resources
            </button>
            <EngineeringMonitor
                v-if="!preview"
                :key="engineeringIdentity"
                :identity="engineeringIdentity"
                :rows="rows"
                :roles="roles"
                :risks="risks"
            />
            <button
                v-if="!preview"
                ref="healthButton"
                :aria-expanded="healthOpen"
                :disabled="saving || !!moving"
                class="shrink-0 border border-slate-200 text-xs"
                @click="toggleHealth"
            >
                <Activity :size="16" class="text-teal-800" />Plan Health
                <span
                    aria-live="polite"
                    class="rounded-full px-2 py-0.5"
                    :class="
                        health.warnings.length
                            ? 'bg-amber-100 text-amber-950'
                            : 'bg-teal-50 text-teal-900'
                    "
                    >{{ health.warnings.length }}
                    {{
                        health.warnings.length === 1 ? 'warning' : 'warnings'
                    }}</span
                >
                <span
                    v-if="health.urgent.length"
                    class="rounded-full bg-red-100 px-2 py-0.5 text-red-900"
                    >{{ health.urgent.length }} urgent</span
                >
            </button>
            <button v-if="mapPreview" class="action" @click="toggleMap">
                Return to Day {{ header.day }}
            </button>
            <StudioPdf
                :review-date="weeklyReviews.at(-1)?.date"
                v-else
                :project="project"
                :name="pdfName"
                :recovery="recoveryMarks"
                :revision="revision"
                :disabled="saving || !!moving"
            />
        </header>
        <nav
            v-if="projectLink && !configuring"
            aria-label="Linked OPPMs"
            class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-teal-900/10 bg-teal-50 px-4 py-1.5 text-teal-950 sm:px-6 print:hidden"
        >
            <button
                v-if="projectLink.direction === 'parent'"
                :disabled="saving || inspecting || !!moving || switchingProject"
                class="cursor-pointer rounded-md border border-teal-700 bg-white px-3 py-1.5 font-semibold hover:bg-teal-100 disabled:opacity-50"
                @click="followProject"
            >
                ← Back to {{ projectLink.title }}
            </button>
            <strong class="text-teal-800"
                >{{
                    projectLink.direction === 'parent' ? 'Parent task' : 'Task'
                }}
                {{ projectLink.row }}</strong
            >
            <span>{{ projectLink.task }}</span>
            <button
                ref="childButton"
                v-if="projectLink.direction === 'child' && !mapOpen"
                :disabled="saving || inspecting || !!moving || switchingProject"
                :aria-expanded="childOpen"
                class="range-action"
                @click="toggleChild"
            >
                <span>{{ childOpen ? 'Hide report' : 'View progress' }}</span>
                <strong
                    v-if="childFlags !== null"
                    class="rounded-full px-2 py-0.5 text-xs"
                    :class="
                        childFlags === 0
                            ? 'bg-teal-100 text-teal-900'
                            : 'bg-red-100 text-red-900'
                    "
                    >{{
                        childFlags < 0
                            ? 'Check unavailable'
                            : childFlags === 0
                              ? 'No flags'
                              : childFlags === 1
                                ? '1 flag'
                                : childFlags + ' flags'
                    }}</strong
                >
            </button>
            <button
                v-if="projectLink.direction === 'child'"
                :disabled="saving || inspecting || !!moving || switchingProject"
                class="action"
                @click="followProject"
            >
                Open child OPPM →
            </button>
            <button
                v-if="
                    !mapOpen && escalations.some((e) => e.action && !e.closedOn)
                "
                class="action"
                :disabled="saving || inspecting || !!moving"
                @click="
                    toggleMap();
                    if (mapOpen) startReview();
                "
            >
                Review corrective actions
            </button>
            <button
                v-if="!mapOpen && recoveries.length"
                :aria-expanded="recoveryOpen"
                :disabled="saving || inspecting || !!moving"
                class="action"
                @click="toggleRecovery"
            >
                Recovery plans ·
                {{ recoveries.filter((t) => !t.closedOn).length }} open
            </button>
            <span v-if="linkError" role="alert" class="text-red-800">{{
                linkError
            }}</span>
        </nav>
        <nav
            aria-label="Document view"
            class="flex flex-wrap items-center justify-between border-b border-slate-200 px-2 py-2 sm:px-6"
        >
            <div class="flex rounded-lg bg-slate-100 p-0.5">
                <button
                    v-for="mode in modes"
                    :key="mode.name"
                    :aria-pressed="focus === (mode.name === 'Focus')"
                    @click="fit(mode.name === 'Focus')"
                >
                    <component :is="mode.icon" :size="15" />{{ mode.name }}
                </button>
            </div>
            <button
                ref="mapButton"
                class="action"
                :aria-expanded="mapOpen"
                :disabled="saving || !!moving || inspecting"
                @click="toggleMap"
            >
                <Compass :size="16" />Execution Map
            </button>
            <div v-if="!preview">
                <button
                    popovertarget="sheet-jump"
                    :disabled="inspecting || saving || !!moving"
                >
                    Jump to…
                </button>
                <div
                    id="sheet-jump"
                    ref="jumpPanel"
                    popover="auto"
                    class="m-auto max-h-[65dvh] w-96 max-w-[94vw] overflow-auto rounded-xl border border-slate-300 bg-white p-3 text-slate-900 shadow-xl backdrop:bg-slate-900/20"
                    @keydown.esc.stop
                >
                    <strong class="block p-2">Jump to a sheet entry</strong>
                    <button
                        v-for="(destination, index) in destinations"
                        :key="index"
                        class="w-full justify-start! text-left focus-visible:bg-teal-100"
                        @click="jumpTo(index)"
                    >
                        {{ destination }}
                    </button>
                </div>
            </div>
            <template v-if="editing">
                <div class="flex items-center gap-1">
                    <button
                        aria-label="Add task"
                        :disabled="inspecting || saving || tasks >= capacity"
                        @click="selected = { row: -5, col: groups.length }"
                    >
                        <Plus :size="15" />Add task
                    </button>
                    <span
                        class="text-xs text-slate-500"
                        :title="
                            tasks >= capacity
                                ? 'Open a task and remove it to free a row.'
                                : 'Tasks on this page'
                        "
                        >{{ tasks }}/{{ capacity }}
                        {{ tasks >= capacity ? '· Full' : '' }}</span
                    >
                </div>
                <div class="flex items-center gap-1">
                    <button
                        aria-label="Add risk"
                        :disabled="inspecting || saving || !availableRisk"
                        @click="selected = { row: -6, col: groups.length }"
                    >
                        <Plus :size="15" />Add risk
                    </button>
                    <span
                        class="text-xs text-slate-500"
                        :title="
                            availableRisk
                                ? 'Available risk row'
                                : 'Open a risk to remove it and free a row.'
                        "
                        >{{ risks.length }}/{{ riskCapacity }}
                        {{ availableRisk ? '' : '· Full' }}</span
                    >
                </div>
                <div class="flex items-center gap-1">
                    <button
                        aria-label="Add objective"
                        :disabled="inspecting || saving || !availableObjective"
                        @click="selected = { row: -7, col: groups.length }"
                    >
                        <Plus :size="15" />Add objective
                    </button>
                    <span
                        class="text-xs text-slate-500"
                        :title="
                            availableObjective
                                ? 'Available objective column'
                                : 'Open an objective to remove it and free a column.'
                        "
                        >{{ groups.length }}/{{ objectiveCapacity }}
                        {{ availableObjective ? '' : '· Full' }}</span
                    >
                </div>
                <div class="flex items-center gap-1">
                    <button
                        aria-label="Add role"
                        :disabled="
                            inspecting || saving || roles.length >= roleCapacity
                        "
                        @click="selected = { row: -8, col: groups.length }"
                    >
                        <Plus :size="15" />Add role
                    </button>
                    <span class="text-xs text-slate-500"
                        >{{ roles.length }}/{{ roleCapacity }}
                        {{ roles.length >= roleCapacity ? '· Full' : '' }}</span
                    >
                </div>
            </template>
            <TaskCalendar
                v-if="updating"
                :rows="rows"
                :dates="calendarLabels"
                :days="days"
                :day="header.day"
                :busy="saving || inspecting || !!moving"
                :message="message"
                @toggle="(row, period) => visitDraft('toggle', { row, period })"
            />
            <div v-if="!preview" class="flex items-center gap-0.5">
                <button
                    aria-label="Undo"
                    aria-keyshortcuts="Meta+Z Control+Z"
                    :title="
                        undoLabel ? 'Undo · ' + undoLabel : 'Nothing to undo'
                    "
                    :disabled="inspecting || saving || !undoLabel"
                    @click="visitDraft('undo')"
                >
                    <Undo2 :size="16" /><span class="hidden sm:inline"
                        >Undo</span
                    >
                </button>
                <button
                    aria-label="Redo"
                    aria-keyshortcuts="Meta+Shift+Z Control+Shift+Z Control+Y"
                    :title="
                        redoLabel ? 'Redo · ' + redoLabel : 'Nothing to redo'
                    "
                    :disabled="inspecting || saving || !redoLabel"
                    @click="visitDraft('redo')"
                >
                    <Redo2 :size="16" /><span class="hidden sm:inline"
                        >Redo</span
                    >
                </button>
            </div>
            <div class="flex items-center gap-0.5">
                <button
                    aria-label="Zoom out"
                    :disabled="zoom <= 0.5"
                    @click="scale(-0.25)"
                >
                    <Minus :size="16" />
                </button>
                <button
                    title="Reset zoom"
                    class="min-w-14 tabular-nums"
                    @click="fit()"
                >
                    {{ Math.round(zoom * 100) }}%
                </button>
                <button
                    aria-label="Zoom in"
                    :disabled="zoom >= 5"
                    @click="scale(0.25)"
                >
                    <Plus :size="16" />
                </button>
                <span
                    class="mx-2 hidden h-5 border-l border-slate-200 sm:block"
                />
                <button aria-label="Fit view" title="Fit view" @click="fit()">
                    <Maximize :size="15" /><span class="hidden sm:inline"
                        >Fit</span
                    >
                </button>
            </div>
        </nav>
        <ExecutiveScore
            v-if="
                (executionMap || execution?.outcome) &&
                !editing &&
                !reviewing &&
                !configuring &&
                presentationStop === null
            "
            :progress="
                summary.find(
                    (s) => s.heading === 'Progress' && !s.note_warnings.length,
                )?.note
            "
            :plan="guide?.scoreboard"
            :day="mapOpen ? visibleDay : (header.day as ReviewDay)"
            :reviews="executionMap"
            :actions="boardDecisions"
            :history="weeklyReviews"
            :disabled="saving || !!moving || inspecting"
            @details="openScoreboard"
        />
        <div
            class="relative flex min-h-0 flex-1"
            :class="{ 'max-lg:flex-col': mapOpen || childOpen || recoveryOpen }"
        >
            <section
                ref="viewport"
                tabindex="0"
                :aria-label="
                    preview
                        ? 'Work plan preview. Drag to pan.'
                        : editing
                          ? 'Edit plan. Drag labels to reorder or click to edit.'
                          : 'Update progress. Enter to select, arrow keys to navigate, Tab for actions, Escape to close.'
                "
                class="workspace flex min-h-0 flex-1 touch-auto overflow-auto select-none focus-visible:outline-teal-700"
                :class="
                    moving || drag?.moved
                        ? 'cursor-grabbing'
                        : timelineColumn ||
                            headerActive ||
                            roleColumn ||
                            objectiveColumn ||
                            detail ||
                            riskY !== undefined ||
                            dashboardY !== undefined ||
                            summaryY !== undefined
                          ? 'cursor-pointer'
                          : 'cursor-grab'
                "
                @pointerdown="startPan"
                @pointermove="pan"
                @lostpointercapture="
                    drag = undefined;
                    moving = undefined;
                "
                @pointerup="endPan"
                @pointerleave="hover = undefined"
                @scroll="onScroll"
                scroll-region
                @keydown="!preview && !inspecting && navigate($event)"
                @keydown.+.prevent="scale(0.25)"
                @keydown.-.prevent="scale(-0.25)"
                @keydown.0="fit()"
            >
                <!-- Pointerup opens the inspector. Suppress the follow-up tap on newly displayed actions. -->
                <svg
                    ref="sheet"
                    @touchend.prevent
                    role="group"
                    :aria-label="project"
                    :viewBox="box.join(' ')"
                    :width="width"
                    :height="(width * box[3]) / box[2]"
                    class="m-auto shrink-0 bg-white text-left"
                    :class="{ paper: !focus }"
                    style="
                        white-space: pre;
                        font-kerning: none;
                        text-rendering: geometricPrecision;
                    "
                >
                    <component
                        v-for="(item, index) in mapPreview ?? elements"
                        v-memo="[item]"
                        :key="index"
                        :is="item.tag"
                        v-bind="item.attrs"
                    >
                        {{ item.text }}
                    </component>
                    <RecoveryMarks v-if="!mapPreview" :marks="recoveryMarks" />
                    <g
                        v-if="timelineColumn"
                        pointer-events="none"
                        aria-hidden="true"
                    >
                        <rect
                            data-cell
                            :x="timelineColumn.x"
                            y="96.375"
                            :width="timelineColumn.w"
                            height="214.5"
                            fill="#0d9488"
                            fill-opacity=".14"
                            stroke="#00695d"
                            :stroke-width="selected ? 1 : 0.5"
                        />
                        <rect
                            :x="timelineColumn.x"
                            y="390.75"
                            :width="timelineColumn.w"
                            height="69.375"
                            fill="#0d9488"
                            fill-opacity=".14"
                            stroke="#00695d"
                            :stroke-width="selected ? 1 : 0.5"
                        />
                    </g>
                    <rect
                        v-if="headerActive"
                        data-cell
                        x="93"
                        y="45.75"
                        width="622.5"
                        height="39.75"
                        fill="#0d9488"
                        fill-opacity=".08"
                        stroke="#00695d"
                        :stroke-width="selected ? 1.2 : 0.6"
                        pointer-events="none"
                    />
                    <rect
                        v-if="roleColumn"
                        data-cell
                        :x="roleColumn.x"
                        y="85.5"
                        :width="roleColumn.w"
                        height="374.625"
                        fill="#0d9488"
                        fill-opacity=".12"
                        stroke="#00695d"
                        :stroke-width="selected ? 1.2 : 0.6"
                        pointer-events="none"
                    />
                    <g
                        v-if="objectiveColumn"
                        pointer-events="none"
                        aria-hidden="true"
                    >
                        <rect
                            :x="objectiveColumn.x"
                            y="96.375"
                            :width="objectiveColumn.w"
                            height="472.875"
                            fill="#0d9488"
                            fill-opacity=".13"
                        />
                        <rect
                            data-cell
                            :x="objectiveColumn.x"
                            y="390.75"
                            :width="objectiveColumn.w"
                            height="178.5"
                            stroke="#00695d"
                            :stroke-width="selected ? 1.2 : 0.6"
                            fill="none"
                        />
                    </g>
                    <rect
                        v-if="
                            riskY !== undefined ||
                            dashboardY !== undefined ||
                            summaryY !== undefined
                        "
                        data-cell
                        :x="summaryY ? 93 : dashboardY ? 350.25 : 36"
                        :y="summaryY ?? dashboardY ?? riskY"
                        :width="summaryY ? 622.5 : dashboardY ? 365.25 : 679.5"
                        :height="dashboardY ? dashboardPitch : riskPitch"
                        fill="#0d9488"
                        fill-opacity=".12"
                        stroke="#00695d"
                        :stroke-width="selected ? 1.2 : 0.6"
                        pointer-events="none"
                    />
                    <g
                        v-if="detail"
                        pointer-events="none"
                        aria-hidden="true"
                        class="print:hidden"
                    >
                        <rect
                            x="36"
                            :y="detail.y"
                            width="679.5"
                            :height="pitch"
                            fill="#0d9488"
                            fill-opacity=".16"
                        />
                        <rect
                            x="36"
                            :y="detail.y"
                            width="2.3"
                            :height="pitch"
                            fill="#00766b"
                        />
                        <rect
                            v-if="detail.column"
                            :x="detail.x"
                            :y="top"
                            :width="detail.w"
                            :height="height"
                            fill="#0d9488"
                            fill-opacity=".14"
                        />
                        <rect
                            data-cell
                            :x="detail.x + 0.3"
                            :y="detail.y + 0.25"
                            :width="detail.w - 0.6"
                            :height="pitch - 0.5"
                            fill="none"
                            stroke="#00695d"
                            :stroke-width="selected ? 1.4 : 1"
                            rx="1"
                        />
                    </g>
                    <g class="print:hidden" v-if="editing && !inspecting">
                        <rect
                            v-if="
                                !moving?.column &&
                                highlightedHandle &&
                                !detail &&
                                riskY === undefined
                            "
                            pointer-events="none"
                            :x="highlightedHandle.left"
                            :y="highlightedHandle.y"
                            :width="715.5 - highlightedHandle.left"
                            :height="highlightedHandle.h"
                            fill="#14b8a6"
                            fill-opacity=".2"
                            stroke="#00796b"
                            stroke-width=".85"
                        />
                        <g
                            v-for="(row, i) in handles"
                            v-show="row.count > 1"
                            :key="'handle' + i"
                            :data-handle="i"
                            class="row-grip"
                            role="button"
                            tabindex="0"
                            :aria-label="
                                'Move ' + row.label + ' · ' + row.title
                            "
                            aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
                            :transform="
                                'translate(' + row.grip + ' ' + row.y + ')'
                            "
                            @keydown.stop="keyboardMove($event, i)"
                            @pointerdown.stop.prevent="startMove($event, i)"
                            @pointermove.stop="hover = undefined"
                            @pointerenter="hover = undefined"
                        >
                            <title>
                                Drag {{ row.label }} or use Alt + ↑ / ↓
                            </title>
                            <rect
                                :width="row.gripWidth"
                                :height="row.h"
                                fill="transparent"
                            />
                            <g
                                class="grip-icon"
                                :transform="
                                    'translate(' + (row.gripWidth - 14) + ' 0)'
                                "
                                pointer-events="none"
                                :class="{
                                    visibleGrip:
                                        !moving?.column && moving?.from === i,
                                }"
                            >
                                <rect
                                    width="14"
                                    :height="row.h"
                                    fill="#00766b"
                                />
                                <g v-for="dx in [5.5, 8.5]" :key="dx">
                                    <circle
                                        v-for="dy in [-2.5, 0, 2.5]"
                                        :key="dy"
                                        :cx="dx"
                                        :cy="row.h / 2 + dy"
                                        r=".85"
                                        fill="white"
                                    />
                                </g>
                            </g>
                        </g>
                        <rect
                            v-if="
                                highlightedColumn &&
                                (highlightedColumn.offset || !objectiveColumn)
                            "
                            pointer-events="none"
                            :x="
                                highlightedColumn.left +
                                highlightedColumn.width *
                                    highlightedColumn.index
                            "
                            :width="highlightedColumn.width"
                            y="96.375"
                            :height="highlightedColumn.bottom - 96.375"
                            fill="#14b8a6"
                            fill-opacity=".17"
                            stroke="#00796b"
                            stroke-width=".85"
                        />
                        <g
                            v-for="(handle, i) in columnHandles"
                            :key="'column-handle' + i"
                            :data-column-handle="i"
                            :data-period-handle="
                                handle.kind === 'period'
                                    ? handle.index
                                    : undefined
                            "
                            :data-objective-handle="
                                handle.offset ? undefined : i
                            "
                            :data-role-handle="
                                handle.kind === 'role'
                                    ? handle.index
                                    : undefined
                            "
                            class="row-grip"
                            role="button"
                            tabindex="0"
                            :aria-label="
                                'Move ' + handle.label + ' · ' + handle.title
                            "
                            aria-keyshortcuts="Alt+ArrowLeft Alt+ArrowRight"
                            :transform="
                                'translate(' +
                                (handle.left + handle.width * handle.index) +
                                ' 390.75)'
                            "
                            @keydown.stop="keyboardMove($event, i, true)"
                            @pointerdown.stop.prevent="
                                startMove($event, i, true)
                            "
                        >
                            <title>
                                Click to inspect {{ handle.label }} or drag left
                                or right to reorder
                            </title>
                            <rect
                                :width="handle.width"
                                :height="handle.bottom - 390.75"
                                fill="transparent"
                            />
                            <g
                                class="grip-icon"
                                pointer-events="none"
                                :class="{
                                    visibleGrip:
                                        moving?.column && moving.from === i,
                                }"
                            >
                                <rect
                                    :width="handle.width"
                                    :y="handle.bottom - 400.25"
                                    height="9"
                                    fill="#00766b"
                                />
                                <g v-for="dy in [172, 175]" :key="dy">
                                    <circle
                                        v-for="dx in [-2.5, 0, 2.5]"
                                        :key="dx"
                                        :cx="handle.width / 2 + dx"
                                        :cy="dy + handle.bottom - 569.25"
                                        r=".8"
                                        fill="white"
                                    />
                                </g>
                            </g>
                        </g>
                        <g
                            v-if="dropX !== undefined && highlightedColumn"
                            pointer-events="none"
                        >
                            <line
                                :x1="dropX"
                                :x2="dropX"
                                y1="96.375"
                                :y2="highlightedColumn.bottom"
                                stroke="white"
                                stroke-width="3"
                            />
                            <line
                                :x1="dropX"
                                :x2="dropX"
                                y1="96.375"
                                :y2="highlightedColumn.bottom"
                                stroke="#00766b"
                                stroke-width="1.7"
                            />
                            <circle
                                :cx="dropX"
                                :cy="highlightedColumn.bottom"
                                r="2.5"
                                fill="#00766b"
                            />
                        </g>
                        <g
                            v-if="dropY !== undefined && highlightedHandle"
                            pointer-events="none"
                        >
                            <line
                                :x1="highlightedHandle.left"
                                :y1="dropY"
                                x2="715.5"
                                :y2="dropY"
                                stroke="white"
                                stroke-width="3"
                            />
                            <line
                                :x1="highlightedHandle.left"
                                :y1="dropY"
                                x2="715.5"
                                :y2="dropY"
                                stroke="#00766b"
                                stroke-width="1.7"
                            />
                            <circle
                                :cx="highlightedHandle.left"
                                :cy="dropY"
                                r="2.5"
                                fill="#00766b"
                            />
                        </g>
                    </g>
                    <ExecutionEvidence
                        v-if="mapOpen"
                        :paper="paper"
                        :highlights="highlights"
                    />
                    <g
                        v-if="
                            configuring &&
                            mapInspector &&
                            mapInspector.tab !== 'Decision'
                        "
                        class="cursor-pointer"
                        fill="transparent"
                    >
                        <rect
                            v-for="(m, i) in dashboard"
                            :key="m.label"
                            @pointerdown.stop
                            :data-pick-metric="m.label"
                            x="350.25"
                            :y="dashboardTop + i * dashboardPitch"
                            width="364.125"
                            :height="dashboardPitch"
                            class="hover:fill-teal-600/20"
                            @pointerup.stop="mapInspector.pick(m.label)"
                        />
                        <template v-if="mapInspector.tab === 'Checkpoints'">
                            <rect
                                v-for="d in days"
                                :key="d"
                                :data-pick-period="d"
                                :x="350.625 + ((d - 1) * 270) / days"
                                :y="top"
                                :width="270 / days"
                                height="214.5"
                                class="hover:fill-teal-600/20"
                                @pointerdown.stop
                                @pointerup.stop="mapInspector.pickPeriod(d)"
                            />
                        </template>
                        <template v-if="mapInspector.tab === 'Leads'">
                            <rect
                                v-for="(_, i) in rows"
                                :key="i"
                                @pointerdown.stop
                                :data-pick-task="i + 1"
                                x="93.375"
                                :y="top + i * pitch"
                                width="621"
                                :height="pitch"
                                class="hover:fill-teal-600/20"
                                @pointerup.stop="
                                    mapInspector.pickTask(taskKeys[i] + 1)
                                "
                            />
                        </template>
                    </g>
                </svg>
                <div
                    v-if="moving && (!moving.column || moving.dragged)"
                    class="pointer-events-none fixed z-30 flex max-w-[min(360px,95vw)] items-center gap-2 rounded-lg border border-teal-700 bg-white px-3 py-2 text-xs shadow-lg"
                    :style="{
                        left:
                            Math.max(
                                4,
                                Math.min(
                                    moving.x + (moving.column ? 140 : 18),
                                    (viewport?.clientWidth ?? 0) - 366,
                                ),
                            ) + 'px',
                        top: Math.max(4, moving.y - 65) + 'px',
                    }"
                >
                    <GripVertical :size="16" class="shrink-0 text-teal-700" />
                    <div>
                        <strong class="text-teal-800"
                            >{{
                                moving.column
                                    ? columnHandles[moving.from].label
                                    : handles[moving.from].label
                            }}
                            {{
                                moving.to === moving.from
                                    ? '· Drag to reorder'
                                    : moving.column
                                      ? (columnHandles[moving.from].kind ===
                                        'period'
                                            ? '→ Day '
                                            : '→ Column ') +
                                        (columnHandles[moving.to].index + 1)
                                      : '→ Position ' +
                                        (moving.to -
                                            handles[moving.from].offset +
                                            1)
                            }}</strong
                        >
                        <div class="font-medium">
                            {{
                                moving.column
                                    ? columnHandles[moving.from].title
                                    : handles[moving.from].title
                            }}
                        </div>
                    </div>
                </div>
                <aside
                    v-if="detail && position && !inspecting"
                    :role="selected ? 'dialog' : 'tooltip'"
                    :aria-label="detail.title"
                    :class="
                        selected
                            ? 'pointer-events-auto cursor-default'
                            : 'pointer-events-none'
                    "
                    @pointerdown.stop
                    @pointermove.stop
                    @pointerup.stop
                    @keydown.enter.stop
                    @keydown.space.stop
                    aria-live="polite"
                    :style="position"
                    class="fixed z-10 max-h-[calc(100dvh-165px)] w-[min(284px,calc(100vw-24px))] overflow-y-auto overscroll-contain rounded-xl bg-white p-3.5 text-[12px] leading-4 shadow-xl ring-1 ring-slate-900/15 print:hidden"
                >
                    <div
                        class="flex items-center justify-between gap-1 font-semibold text-teal-800"
                    >
                        <span
                            >Task {{ detail.row }} · {{ detail.heading }}</span
                        >
                        <span
                            v-if="selected"
                            class="rounded bg-teal-50 px-1.5 py-0.5 text-[10px]"
                            >Pinned</span
                        >
                    </div>
                    <h2 class="mt-1.5 text-sm leading-5 font-semibold">
                        {{ detail.title }}
                    </h2>
                    <button
                        v-if="
                            selected &&
                            projectLink?.direction === 'child' &&
                            detail.row === projectLink.row &&
                            !childOpen &&
                            !mapOpen
                        "
                        class="range-action mt-2 w-full"
                        @click="toggleChild"
                    >
                        View progress
                    </button>
                    <button
                        v-if="
                            selected &&
                            projectLink?.direction === 'child' &&
                            detail.row === projectLink.row
                        "
                        class="action my-2 w-full"
                        :disabled="saving || !!moving || switchingProject"
                        @click="followProject"
                    >
                        Open {{ projectLink.title }} →
                    </button>
                    <p class="mt-1 text-slate-600">{{ detail.description }}</p>
                    <div
                        class="mt-2.5 flex justify-between border-t border-slate-200 pt-2 text-slate-600"
                    >
                        <span>{{ detail.windowLabel }}</span
                        ><span
                            >{{ detail.completed }} of {{ detail.total }}
                            {{ (periodDays ?? 1) > 1 ? 'periods' : 'days' }}
                            complete</span
                        >
                    </div>
                    <p class="mt-1 flex justify-between text-slate-600">
                        Accountable
                        <strong class="font-semibold text-slate-800">{{
                            detail.owner
                        }}</strong>
                    </p>
                    <p class="mt-1 flex justify-between text-slate-600">
                        Serves
                        <strong class="font-semibold text-slate-800">{{
                            detail.objectives || 'No objectives'
                        }}</strong>
                    </p>
                    <p
                        v-if="detail.assigned"
                        class="mt-3 rounded-md bg-teal-50 px-2.5 py-2 text-teal-900"
                    >
                        <strong>Read only · Linked to timeline</strong><br />
                        {{
                            detail.finished
                                ? 'All scheduled work is complete. Reopen a day to clear the circles.'
                                : 'Complete all scheduled work to fill the assigned circles.'
                        }}
                    </p>
                    <button
                        v-if="updating && selected && detail.action"
                        type="button"
                        class="action mt-3 w-full"
                        :disabled="saving"
                        @click="visitDraft()"
                    >
                        <RotateCcw v-if="detail.action.done" :size="15" /><Check
                            v-else
                            :size="15"
                        />
                        {{
                            saving
                                ? 'Saving…'
                                : detail.action.done
                                  ? 'Reopen'
                                  : 'Mark complete'
                        }}
                    </button>
                    <div
                        v-if="updating && selected && detail.action"
                        class="mt-1 grid gap-1"
                    >
                        <button
                            type="button"
                            class="range-action"
                            aria-label="Complete through here"
                            :disabled="saving || detail.action.throughDone"
                            @click="visitDraft('through')"
                        >
                            Complete through here
                            <span>{{
                                detail.action.start === detail.action.marker
                                    ? ((periodDays ?? 1) > 1
                                          ? 'Period '
                                          : 'Day ') + detail.action.marker
                                    : 'Days ' +
                                      detail.action.start +
                                      '–' +
                                      detail.action.marker
                            }}</span>
                        </button>
                        <button
                            type="button"
                            class="range-action"
                            aria-label="Complete entire task"
                            :disabled="saving || detail.finished"
                            @click="visitDraft('entire')"
                        >
                            Complete entire task
                            <span
                                >{{ detail.total }}
                                {{ detail.total === 1 ? 'day' : 'days' }}</span
                            >
                        </button>
                    </div>
                    <template v-if="editing">
                        <button
                            v-if="selected"
                            class="mt-1 w-full text-teal-800"
                            :disabled="saving"
                            @click="openInspector"
                        >
                            Inspect task
                        </button>
                        <button
                            v-if="selected && selected.col < groups.length"
                            class="mt-1 w-full text-teal-800"
                            @click="selected = { row: -1, col: selected.col }"
                        >
                            Inspect objective
                        </button>
                        <button
                            v-if="selected && selected.col >= roleStart"
                            class="mt-1 w-full text-teal-800"
                            @click="selected = { row: -2, col: selected.col }"
                        >
                            Inspect role
                        </button>
                        <button
                            v-if="
                                selected &&
                                selected.col >= dayStart &&
                                selected.col < roleStart
                            "
                            class="mt-1 w-full text-teal-800"
                            :disabled="saving"
                            @click="selected = { row: -4, col: selected.col }"
                        >
                            Inspect timeline
                        </button>
                    </template>
                </aside>
            </section>
            <PresentationTrends
                v-if="visibleHistory"
                class="max-lg:hidden!"
                :history="visibleHistory"
                :step="presentationStop ?? 0"
            />
            <PlanHealth
                v-if="healthOpen"
                v-bind="health"
                :day="header.day"
                @close="closeInspector"
                @open="reviewFinding"
                ><StudioAiReview
                    :key="revision"
                    v-model="aiFindings"
                    :plan="props"
                    @open="reviewFinding($event, false)"
            /></PlanHealth>
            <TimelineInspector
                v-else-if="selected?.row === -4"
                ref="inspector"
                :period-days="periodDays"
                :dates="dates"
                :milestones="milestones"
                :risks="risks"
                :capacity="periodCapacity"
                :rows="rows"
                :report-day="header.day"
                :day="selected.col - dayStart + 1"
                @choose="selected = { row: -4, col: dayStart + $event - 1 }"
                @inspect="selected = { row: $event, col: groups.length }"
                @close="closeInspector"
            />
            <HeaderInspector
                v-else-if="selected?.row === -3"
                ref="inspector"
                :header="header"
                :days="days"
                @close="closeInspector"
            />
            <RolesInspector
                v-else-if="selected?.row === -2 || selected?.row === -8"
                :creating="selected.row === -8"
                ref="inspector"
                :roles="roles"
                :rows="rows"
                :risks="risks"
                :index="selected.col - roleStart"
                @choose="selected = { row: -2, col: roleStart + $event }"
                @close="closeInspector"
            />
            <ObjectiveInspector
                v-else-if="selected?.row === -7 && availableObjective"
                ref="inspector"
                :creating="availableObjective"
                :groups="groups"
                :rows="rows"
                :risks="risks"
                :index="-1"
                @close="closeInspector"
            />
            <ObjectiveInspector
                v-else-if="selected?.row === -1"
                :key="selected.col"
                ref="inspector"
                :groups="groups"
                :rows="rows"
                :risks="risks"
                :index="selected.col"
                @choose="selected = { row: -1, col: $event }"
                @inspect="selected = { row: $event, col: groups.length }"
                @close="closeInspector"
            />
            <SummaryInspector
                v-else-if="inspecting && summaryIndex >= 0"
                :key="summaryIndex"
                ref="inspector"
                :summary="summary"
                :editing="editing"
                :index="summaryIndex"
                :risks="risks"
                :capacity="forecastCapacity"
                :hidden="hiddenForecasts"
                @choose="selectSummary"
                @close="closeInspector"
            />
            <DashboardInspector
                v-else-if="inspecting && dashboardIndex >= 0"
                ref="inspector"
                :editing="editing"
                :measures="measures"
                :linked-funding="!independent"
                :dashboard="dashboard"
                :capacity="metricCapacity"
                :selected-label="dashboard[dashboardIndex]?.label"
                @close="closeInspector"
            />
            <RiskInspector
                :days="days"
                v-else-if="selected?.row === -6 && availableRisk"
                ref="inspector"
                creating
                :risk="{
                    id: availableRisk.id,
                    review_day: null,
                    manual_forecast: false,
                    title: '',
                    status: 'pending',
                    objective_impact: {},
                    raci: {},
                    target_or_threshold: '',
                    summary: availableRisk.forecast ? '' : null,
                }"
                :index="availableRisk.slot - 1"
                :roles="roles"
                :groups="groups"
                @close="closeInspector"
            />
            <RiskInspector
                :days="days"
                v-else-if="inspecting && riskIndex >= 0"
                :key="riskIndex"
                ref="inspector"
                :editing="editing"
                :risk="risks[riskIndex]"
                :index="riskIndex"
                :roles="roles"
                :groups="groups"
                @close="closeInspector"
            />
            <TaskInspector
                v-else-if="inspecting && selected"
                :risks="risks"
                :summary="summary"
                :dashboard="dashboard"
                :key="selected.row"
                ref="inspector"
                :index="selected.row === -5 ? tasks : selected.row"
                :creating="selected.row === -5"
                :report-day="header.day"
                :rows="rows"
                :roles="roles"
                :groups="groups"
                :days="days"
                @close="closeInspector"
            />
            <aside
                v-if="recoveryOpen && projectLink && !healthOpen"
                aria-label="Recovery plans"
                class="shrink-0 space-y-3 overflow-y-auto border-teal-900/15 bg-[#f5faf7] p-4 text-teal-950 max-lg:max-h-[50%] max-lg:border-t lg:w-[26rem] lg:border-l print:hidden"
            >
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold">Recovery plans</h2>
                    <button
                        aria-label="Close recovery plans"
                        @click="toggleRecovery"
                    >
                        Close
                    </button>
                </div>
                <p class="text-xs">
                    Linked to {{ projectLink.title }} · {{ projectLink.task }}.
                    Saved on this Mac. No messages are sent.
                </p>
                <RecoveryPlan
                    v-for="thread in recoveries"
                    :key="thread.version"
                    :thread="thread"
                    :revision="revision"
                    :parent="projectLink.direction === 'child'"
                    :editable="!preview && !saving && !moving"
                />
            </aside>
            <ChildReport
                v-if="projectLink?.direction === 'child'"
                :key="revision"
                :open="childOpen && !mapOpen && !inspecting && !healthOpen"
                :revision="revision"
                :escalations="escalations"
                :editable="!preview && !saving && !moving"
                :presenting="presentationStop !== null"
                @snapshot="reportSnapshot = $event"
                @flags="childFlags = $event"
                :title="projectLink.title"
                @close="toggleChild"
            />
            <ExecutionReview
                v-if="mapOpen && reviewing"
                ref="reviewPanel"
                :history="weeklyReviews"
                :recoveries="recoveries"
                :escalations="escalations"
                :decisions="boardDecisions"
                :mapping="execution"
                :revision="revision"
                :dashboard="dashboard"
                :wig="execution?.wig || header.objective"
                :cutoff="
                    (periodDays && periodDays > 1 ? 'Period ' : 'Day ') +
                    header.day
                "
                :owners="[header.project_leader, ...roles.map((r) => r.name)]"
                @close="reviewing = false"
            />
            <ExecutionInspector
                v-else-if="mapOpen && configuring"
                ref="mapInspector"
                :mapping="execution"
                :plan="props"
                :task-keys="taskKeys"
                :objective="header.objective"
                @close="configuring = false"
                @saved="
                    configuring = false;
                    discipline = 0;
                    mapOpen = true;
                "
            />
            <ExecutionMap
                ref="mapPanel"
                :revision="revision"
                :active-day="header.day"
                :actions="boardDecisions"
                :wig="execution?.wig || header.objective"
                @draft="draftCommitment"
                :weekly-reviews="weeklyReviews"
                v-else-if="mapOpen"
                @edit="editMap"
                @review="startReview"
                @decide="decisions?.open()"
                @summary="decisions?.open(true)"
                @archive="decisions?.open(false, true)"
                :has-reviews="weeklyReviews.length > 0"
                :has-decisions="boardDecisions.length > 0"
                :guide="guide"
                :history="boardHistory"
                :notes="boardNotes"
                :recovery-audience="recoveryBrief?.audience"
                :linked="linkedNotes"
                :linked-failed="childFlags === -1"
                :change="change"
                :comparison-failed="comparisonFailed"
                v-model:trends="showTrends"
                v-model="discipline"
                v-model:day="mapDay"
                v-model:stop="presentationStop"
                :reviews="executionMap"
                @close="toggleMap"
            >
                <div style="display: flex; width: 100%; height: 100%; gap: 1vw">
                    <svg
                        :viewBox="box.join(' ')"
                        role="img"
                        :aria-label="
                            guide?.project ?? 'The First 100 Orders · Day 14'
                        "
                        style="
                            width: 100%;
                            min-width: 0;
                            height: 100%;
                            display: block;
                            white-space: pre;
                            font-kerning: none;
                            text-rendering: geometricPrecision;
                        "
                    >
                        <rect
                            :x="box[0]"
                            :y="box[1]"
                            :width="box[2]"
                            :height="box[3]"
                            fill="white"
                        />
                        <component
                            v-for="(item, index) in mapPreview ?? elements"
                            v-memo="[item]"
                            :key="index"
                            :is="item.tag"
                            v-bind="item.attrs"
                        >
                            {{ item.text }}
                        </component>
                        <RecoveryMarks
                            v-if="!mapPreview"
                            :marks="recoveryMarks"
                        />
                        <ExecutionEvidence
                            :paper="paper"
                            :highlights="highlights"
                        />
                    </svg>
                    <PresentationTrends
                        v-if="visibleHistory"
                        :history="visibleHistory"
                        :step="presentationStop ?? 0"
                    />
                </div>
            </ExecutionMap>
            <ResourcePlanner
                :project="project"
                v-if="resourceOpen && !preview && !inspecting"
                :key="resourceKey"
                :rows="rows"
                :roles="roles"
                :days="days"
                :dates="dates"
                :history="resourceHistory"
                :problem="resourceError"
                @save="savePool"
                @close="resourceOpen = false"
            />
            <BoardDecisions
                v-if="mapOpen"
                ref="decisions"
                :items="boardDecisions"
                :project="header.project"
                :reviews="weeklyReviews"
                :revision="revision"
                :owners="[header.project_leader, ...roles.map((r) => r.name)]"
                :next="weeklyReviews.at(-1)?.next"
                :question="boardNotes?.decision ?? execution?.decision"
                @review="startReview"
            />
        </div>
        <footer
            v-if="!preview"
            class="flex flex-wrap items-center gap-3 border-t border-slate-200 px-4 py-2 text-xs text-slate-600 sm:px-6"
        >
            <span class="flex items-center gap-1.5 font-medium text-teal-800"
                ><Check :size="14" />
                {{ edited ? 'Session draft' : 'Starting plan' }}</span
            >
            <StudioYaml
                ref="yamlDialog"
                :resources="resourceHistory"
                :project="project"
                :restore-resources="restoreResources"
                :starter="starterYaml"
                :disabled="saving || inspecting || !!moving"
                @imported="openedPlan()"
            />
            <StudioAiUpdate
                v-if="updating"
                :key="revision"
                :plan="props"
                :disabled="saving || inspecting || !!moving"
                @applied="closeInspector"
            />
            <PlanComparison
                :sections="comparison"
                :project="project"
                :independent="independent"
                :disabled="saving || inspecting || !!moving"
                :urgent="
                    health.urgent.map((item) => item.label + ' · ' + item.title)
                "
            />
            <GuestPrivacy
                :disabled="saving || inspecting || !!moving"
                @changed="localDialog?.refresh()"
            />
            <span
                v-if="localProject"
                class="font-medium text-teal-800"
                role="status"
                >{{
                    localProject.savedAt
                        ? 'Saved on this Mac'
                        : 'Changes save on this Mac'
                }}</span
            >
            <LocalDraft
                v-else
                ref="localDialog"
                :autosave-from="autosaveFrom"
                :project="project"
                :disabled="saving || inspecting || !!moving"
                :snapshot="snapshot"
                :revision="revision"
                :current="currentStats"
                :baseline="baselineStats"
                @restored="openedPlan()"
            />
            <button
                v-if="edited || redoLabel"
                :disabled="saving || inspecting"
                @click="visitDraft('reset')"
            >
                <RotateCcw :size="13" /> Reset
            </button>
            <span v-if="message" role="alert" class="text-red-800">{{
                message
            }}</span>
            <span>{{ tasks }} tasks</span
            ><span class="hidden sm:inline">{{ objectives }} objectives</span
            ><span
                >{{ days }}
                {{
                    periodDays === 31
                        ? 'months'
                        : periodDays === 14
                          ? 'fortnights'
                          : periodDays === 7
                            ? 'weeks'
                            : periodDays === 3
                              ? '3-day periods'
                              : 'days'
                }}</span
            >
            <span class="ml-auto hidden sm:inline">{{
                inspecting
                    ? healthOpen
                        ? 'Reviewing plan health · Esc to close'
                        : selected?.row === -8
                          ? 'Adding role · Esc to close'
                          : selected?.row === -7
                            ? 'Adding objective · Esc to close'
                            : selected?.row === -6
                              ? 'Adding risk · Esc to close'
                              : timelineColumn
                                ? 'Editing timeline · Esc to close'
                                : headerActive
                                  ? 'Editing project header · Esc to close'
                                  : roleColumn
                                    ? 'Editing roles · Esc to close'
                                    : objectiveColumn
                                      ? 'Editing objective · Esc to close'
                                      : summaryIndex >= 0
                                        ? 'Editing forecast · Esc to close'
                                        : dashboardIndex >= 0
                                          ? 'Editing dashboard · Esc to close'
                                          : riskIndex >= 0
                                            ? 'Editing risk · Esc to close'
                                            : 'Editing task · Esc to close'
                    : selected
                      ? 'Arrows to move · Tab for actions · Esc to clear'
                      : updating
                        ? 'Enter to select · Arrows to move · Tab for actions'
                        : tasks >= capacity
                          ? 'Drag task numbers, risk letters or objective labels to reorder · Open an item to remove it.'
                          : 'Drag task numbers, risk letters or objective labels to reorder · Click a label to edit'
            }}</span>
        </footer>
    </main>
</template>
<style scoped>
.row-grip {
    cursor: grab;
    touch-action: none;
    outline: none;
}
.grip-icon {
    opacity: 0;
}
.row-grip:hover .grip-icon,
.row-grip:focus-visible .grip-icon,
.visibleGrip {
    opacity: 1;
}

.workspace {
    background-color: #edf1f3;
    background-image: radial-gradient(#cfd7da 0.7px, transparent 0.85px);
    background-size: 16px 16px;
}
.paper {
    box-shadow:
        0 0 0 1px #182b3912,
        0 2px 4px #182b390d,
        0 10px 26px #182b3912;
}
button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 32px;
    padding: 0 9px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 500;
    color: #475569;
}
button:hover {
    background: #e8eef0;
}
button.action {
    background: #096758;
    color: white;
}
button.action:hover {
    background: #10483f;
}
button.range-action {
    justify-content: space-between;
    color: #096758;
    background: #edf7f5;
    font-weight: 600;
}
button.range-action:hover:not(:disabled) {
    background: #d6eee9;
}
.range-action span {
    font-size: 11px;
    font-weight: 500;
}
button:disabled {
    opacity: 0.4;
    cursor: default;
}
button[aria-pressed='true'] {
    background: white;
    color: #096758;
    box-shadow: 0 1px 3px #1b374524;
    font-weight: 600;
}
@media (max-width: 400px) {
    button {
        padding: 0 6px;
    }
}
</style>
