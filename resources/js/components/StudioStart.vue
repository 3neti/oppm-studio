<script setup lang="ts">
import { useForm, useHttp, router } from '@inertiajs/vue3';
import {
    PanelRightOpen,
    PanelRightClose,
    FilePlus2,
    FolderOpen,
    LibraryBig,
    Sparkles,
    Download,
    Plus,
} from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import {
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
import StudioSetupAssignments from '@/components/StudioSetupAssignments.vue';
import StudioSetupColumns from '@/components/StudioSetupColumns.vue';
import StudioSetupEditor from '@/components/StudioSetupEditor.vue';
import StudioSetupForecast from '@/components/StudioSetupForecast.vue';
import type {
    ForecastRow,
    SetupForecast,
} from '@/components/StudioSetupForecast.vue';
import StudioSetupRisks from '@/components/StudioSetupRisks.vue';
import type { SetupRisk } from '@/components/StudioSetupRisks.vue';
import { previewPlan, createPlan, blankPdf, importYaml } from '@/routes/studio';
const props = defineProps<{
    edited: boolean;
    startBlank: boolean;
    disabled: boolean;
    focus: boolean;
    starter: string;
    grid: number[];
    paper: number[];
    elements: {
        tag: string;
        attrs: Record<string, string | number>;
        text?: string;
    }[];
    capacity: number;
    periodCapacity: number;
    objectiveCapacity: number;
    roleCapacity: number;
    riskCapacity: number;
    forecastCapacity: number;
}>();
const emit = defineEmits<{
    view: [boolean];
    created: [boolean];
    yaml: [mode: 'ai' | 'import'];
    local: [];
}>();
const modal = ref<HTMLDialogElement>();
const stage = ref<'home' | 'blank' | 'open'>('home');
const loading = ref(false);
const error = ref('');
function newTask(code: string) {
    const raci: Record<string, string> = { [code]: 'A/R' };

    return { title: '', start: 1, end: 1, key_results: ['G1'], raci };
}
const form = useForm({
    project: '',
    leader: '',
    objective: '',
    days: 14,
    metric: '',
    target: 1,
    objectives: [{ label: '', target: '' }],
    roles: [{ code: 'PL', name: '' }],
    tasks: [newTask('PL')],
    risks: [] as SetupRisk[],
    forecast: { summary: {}, manual: {} } as SetupForecast,
});
const editingColumn = ref(false);
const editingRisk = ref(false);
const editingForecast = ref(false);
const forecastRows = ref<ForecastRow[]>([]);
const omittedRisks = computed(() =>
    form.risks
        .filter(
            (risk) =>
                !forecastRows.value.some(
                    (row) => row.heading === 'Risk ' + risk.id,
                ),
        )
        .map((risk) => risk.id),
);
function removeRisk(index: number) {
    delete form.forecast.manual[form.risks[index].id];
    form.risks.splice(index, 1);
}
const objectives = computed(() =>
    form.objectives.map((row, i) =>
        i
            ? row
            : {
                  label: row.label || form.metric.trim(),
                  target: row.target || String(form.target),
              },
    ),
);
const roles = computed(() =>
    form.roles.map((row, i) =>
        i ? row : { code: row.code, name: row.name || form.leader.trim() },
    ),
);
function setObjective(index: number, label: string, target: string) {
    form.objectives[index] = { label, target };
}
function setRole(index: number, code: string, name: string) {
    const old = form.roles[index]?.code;

    if (old && old !== code) {
        for (const task of [...form.tasks, ...form.risks]) {
            if (task.raci[old]) {
                task.raci[code] = task.raci[old];
                delete task.raci[old];
            }
        }
    }

    form.roles[index] = { code, name };
}
function removeColumn(kind: 'role' | 'objective', index: number) {
    const key = kind === 'role' ? form.roles[index].code : 'G' + (index + 1);
    const blocked = form.tasks.findIndex((task) =>
        kind === 'role'
            ? task.raci[key] && Object.keys(task.raci).length === 1
            : task.key_results.length === 1 && task.key_results[0] === key,
    );

    if (blocked >= 0) {
        status.value =
            'Assign Task ' +
            (blocked + 1) +
            ' another ' +
            kind +
            ' before removing this column.';

        return;
    }

    if (kind === 'role') {
        const owner = form.risks.find(
            (risk) => risk.raci[key] && Object.keys(risk.raci).length === 1,
        );

        if (owner) {
            status.value =
                'Assign Risk ' +
                owner.id +
                ' another role before removing this column.';

            return;
        }

        form.roles.splice(index, 1);

        for (const task of [...form.tasks, ...form.risks]) {
            delete task.raci[key];
        }
    } else {
        form.objectives.splice(index, 1);
        const renumber = (id: string) =>
            Number(id.slice(1)) > index + 1
                ? 'G' + (Number(id.slice(1)) - 1)
                : id;

        for (const risk of form.risks) {
            risk.objective_impact = Object.fromEntries(
                Object.entries(risk.objective_impact)
                    .filter(([id]) => id !== key)
                    .map(([id, value]) => [renumber(id), value]),
            );
        }

        for (const task of form.tasks) {
            task.key_results = task.key_results
                .filter((id) => id !== key)
                .map(renumber);
        }
    }
}
function assignRole(row: number, code: string, value: string) {
    const assignments = (form.tasks[row] ?? form.risks[row - form.tasks.length])
        .raci;

    if (value) {
        assignments[code] = value;
    } else {
        delete assignments[code];
    }
}
const sheet = shallowRef<typeof props.elements>();
const preview = useHttp<
    ReturnType<typeof form.data>,
    { elements: typeof props.elements; rows: ForecastRow[] }
>(form.data());
const status = ref('');
const showSetup = ref(true);
const compact = useMediaQuery('(max-width: 1023px), (pointer: coarse)');
const sheetArea = ref<HTMLDivElement>();
const magnification = ref<'Fit' | 'Enlarge' | 'Timeline'>('Fit');
const scheduleView = computed(
    () => compact.value && magnification.value === 'Timeline' && timeline.value,
);
const viewBox = computed(() =>
    scheduleView.value
        ? [350.25, 79, 270, 232]
        : props.focus
          ? props.grid
          : props.paper,
);
function setView(mode: boolean) {
    magnification.value = 'Fit';
    emit('view', mode);
}
async function magnify(level: typeof magnification.value) {
    magnification.value = level;
    await nextTick();
    const area = sheetArea.value;

    if (!area) {
        return;
    }

    area.scrollTo({ left: 0, top: 0 });
}

const setup = ref<HTMLFormElement>();
const activeField = ref('');
const renderedCount = ref(0);
const renderedDays = ref(0);
const timeline = computed(
    () =>
        renderedCount.value === form.tasks.length &&
        renderedDays.value === form.days &&
        !form.processing,
);
// The setup renderer leaves 18 PDF points for task entry below the scheduled rows.
const entryHeight = 18;
const rowHeight = computed(() => {
    const count = renderedCount.value;

    if (!count) {
        return 9.75;
    }

    return (214.5 - (count < props.capacity ? entryHeight : 0)) / count;
});
const inlineInput = ref<HTMLInputElement>();
const entry = ref<{ index: number; added: boolean; original: string }>();
const emptyIndex = computed(() =>
    form.tasks.findIndex((task) => !task.title.trim()),
);
const entryY = computed(() => {
    const index = entry.value?.index ?? emptyIndex.value;

    return index >= 0 && index < renderedCount.value
        ? 96.375 + (index + 0.5) * rowHeight.value - entryHeight / 2
        : renderedCount.value
          ? 310.875 - entryHeight
          : 96.375;
});
async function startTask(existing?: number) {
    if (entry.value || drawing.value || form.processing) {
        return;
    }

    const added = existing === undefined && emptyIndex.value < 0;

    if (added && form.tasks.length >= props.capacity) {
        return;
    }

    const index = existing ?? (added ? form.tasks.length : emptyIndex.value);

    if (added) {
        form.tasks.push(newTask(form.roles[0].code));
    }

    entry.value = { index, added, original: form.tasks[index].title };
    await nextTick();
    inlineInput.value?.focus({ preventScroll: true });
}
function endTask(cancel = false) {
    if (!entry.value) {
        return;
    }

    const { index, added, original } = entry.value;
    entry.value = undefined;
    const task = form.tasks[index];
    task.title = cancel ? original : task.title.trim();

    if (added && !task.title) {
        form.tasks.splice(index, 1);
    }
}

const drawing = ref<{
    pointer: number | 'keyboard';
    row: number;
    anchor: number;
    start: number;
    end: number;
}>();
const range = computed(() => drawing.value && form.tasks[drawing.value.row]);

function dayAt(event: PointerEvent) {
    const rect = (
        event.currentTarget as SVGRectElement
    ).getBoundingClientRect();
    const column = Math.floor(
        ((event.clientX - rect.left) * renderedDays.value) / rect.width,
    );

    return Math.min(renderedDays.value, Math.max(1, column + 1));
}
function beginRange(event: PointerEvent, row: number) {
    if (drawing.value || !event.isPrimary || event.button !== 0) {
        return;
    }

    if (entry.value) {
        if (!form.tasks[entry.value.index].title.trim()) {
            inlineInput.value?.focus();

            return;
        }

        endTask();
    }

    finishField();
    (event.currentTarget as SVGRectElement).setPointerCapture(event.pointerId);
    const { start, end } = form.tasks[row];
    drawing.value = {
        pointer: event.pointerId,
        row,
        anchor: dayAt(event),
        start,
        end,
    };
    moveRange(event);
}
function moveRange(event: PointerEvent) {
    const drag = drawing.value;

    if (!drag || drag.pointer !== event.pointerId) {
        return;
    }

    const day = dayAt(event);
    const task = form.tasks[drag.row];
    task.start = Math.min(drag.anchor, day);
    task.end = Math.max(drag.anchor, day);
}
function finishRange(event: PointerEvent) {
    if (drawing.value?.pointer !== event.pointerId) {
        return;
    }

    moveRange(event);
    drawing.value = undefined;
}
function cancelRange(event?: PointerEvent) {
    const drag = drawing.value;

    if (!drag || (event && drag.pointer !== event.pointerId)) {
        return;
    }

    Object.assign(form.tasks[drag.row], { start: drag.start, end: drag.end });
    drawing.value = undefined;
}

function scheduleKey(event: KeyboardEvent, row: number) {
    const task = form.tasks[row];
    const key = event.key;

    if (
        !['Enter', ' ', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(
            key,
        ) ||
        event.altKey ||
        event.metaKey ||
        event.ctrlKey
    ) {
        return;
    }

    event.preventDefault();

    if (drawing.value && drawing.value.pointer !== 'keyboard') {
        return;
    }

    const confirm = key === 'Enter' || key === ' ';

    if (confirm && drawing.value) {
        drawing.value = undefined;

        return;
    }

    drawing.value ??= {
        pointer: 'keyboard',
        row,
        anchor: task.start,
        start: task.start,
        end: task.end,
    };

    if (confirm) {
        return;
    }

    const current = event.shiftKey ? task.end : task.start;
    const next =
        key === 'Home'
            ? 1
            : key === 'End'
              ? renderedDays.value
              : current + (key === 'ArrowRight' ? 1 : -1);
    const day = Math.min(renderedDays.value, Math.max(1, next));

    if (event.shiftKey) {
        task.end = Math.max(task.start, day);
    } else {
        task.start = task.end = day;
    }
}

function commitSchedule() {
    if (drawing.value?.pointer === 'keyboard') {
        drawing.value = undefined;
    }
}

const triggerLabel = ref('');
function rememberTrigger(event: KeyboardEvent) {
    if (
        event.target instanceof SVGElement &&
        ['Enter', ' '].includes(event.key)
    ) {
        triggerLabel.value = event.target.getAttribute('aria-label') ?? '';
    }
}

// Keep hit areas in the renderer's PDF coordinates so the SVG scales them in both views.
const inlineFields = [
    {
        field: 'project',
        inputX: 345,
        limit: 64,
        label: 'Project name',
        x: 300,
        y: 46,
        width: 318,
        height: 20,
    },
    {
        field: 'leader',
        inputX: 175,
        limit: 24,
        label: 'Project leader',
        x: 93,
        y: 46,
        width: 207,
        height: 20,
    },
    {
        field: 'days',
        inputX: 650,
        limit: undefined,
        label: 'Days',
        x: 618,
        y: 46,
        width: 97.5,
        height: 20,
    },
    {
        field: 'objective',
        inputX: 174,
        limit: 180,
        label: 'Project objective',
        x: 93,
        y: 66,
        width: 622.5,
        height: 19.5,
    },
    {
        field: 'metric',
        inputX: 351,
        limit: 18,
        label: 'Measure',
        x: 350.25,
        y: 460.125,
        width: 286.75,
        height: 69,
    },
    {
        field: 'target',
        inputX: 638,
        limit: undefined,
        label: 'Target',
        x: 637,
        y: 460.125,
        width: 78.5,
        height: 69,
    },
] as const;
type InlineField = (typeof inlineFields)[number];
const fieldEdit = ref<{ region: InlineField; original: string | number }>();
const fieldInput = ref<HTMLInputElement>();

const editorBox = computed(() => {
    const region = fieldEdit.value?.region;

    if (!region) {
        return {};
    }

    const dashboard = region.field === 'metric' || region.field === 'target';

    return {
        x: region.inputX,
        y: dashboard ? 472 : region.y,
        width:
            (region.field === 'metric' ? 431 : region.x + region.width) -
            region.inputX,
        height: dashboard ? 18 : region.height,
    };
});
const numericMax = computed(() => {
    switch (fieldEdit.value?.region.field) {
        case 'target':
            return 999999999;
        case 'days':
            return props.periodCapacity;
        default:
            return undefined;
    }
});

watch(
    () =>
        Boolean(
            entry.value ||
            fieldEdit.value ||
            editingRisk.value ||
            editingColumn.value ||
            editingForecast.value,
        ),
    (open) => {
        if (open || !triggerLabel.value) {
            return;
        }

        const label = triggerLabel.value;
        triggerLabel.value = '';
        nextTick(() => {
            if (
                document.activeElement !== document.body &&
                document.activeElement !== modal.value
            ) {
                return;
            }

            const trigger = modal.value?.querySelector<SVGElement>(
                '[aria-label="' + CSS.escape(label) + '"]',
            );
            (
                trigger ?? modal.value?.querySelector<SVGElement>('.region')
            )?.focus();
        });
    },
);

function finishField(cancel = false) {
    const edit = fieldEdit.value;

    if (!edit) {
        return;
    }

    if (cancel) {
        Object.assign(form, { [edit.region.field]: edit.original });
    }

    fieldEdit.value = undefined;
}

const regions = computed(() => {
    const count = renderedCount.value;
    const pitch = rowHeight.value;
    const rows = count === form.tasks.length ? count : count ? 0 : 1;

    return [
        ...inlineFields,
        ...Array.from({ length: rows }, (_, i) => ({
            field: 'task-' + i,
            label: 'Task ' + (i + 1),
            x: 36,
            y: 96.375 + i * pitch,
            width: 679.5,
            height: pitch,
        })),
    ];
});
async function focusField(field: string) {
    const region = inlineFields.find((item) => item.field === field);

    if (region) {
        if (fieldEdit.value?.region.field !== region.field) {
            fieldEdit.value = { region, original: form[region.field] };
        }

        await nextTick();
        fieldInput.value?.focus({ preventScroll: true });
        fieldInput.value?.select();

        return;
    }

    if (!showSetup.value && field.startsWith('task-')) {
        await startTask(Number(field.slice(5)));

        return;
    }

    const input = setup.value?.elements.namedItem(field);

    if (
        input instanceof HTMLInputElement ||
        input instanceof HTMLTextAreaElement
    ) {
        input.focus({ preventScroll: true });
        input.scrollIntoView({ block: 'nearest' });
    }
}
function trackField(event: FocusEvent) {
    const input = event.target;
    activeField.value =
        input instanceof HTMLInputElement ||
        input instanceof HTMLTextAreaElement
            ? input.name.split('.')[0]
            : '';
}

watch(
    () =>
        drawing.value
            ? undefined
            : stage.value === 'blank' && form.isDirty
              ? form.data()
              : null,
    (data, _, cleanup) => {
        if (data === undefined) {
            return;
        }

        if (!data) {
            sheet.value = undefined;
            forecastRows.value = [];
            renderedCount.value = 0;
            status.value = '';

            return;
        }

        let current = true;
        status.value = 'Updating preview…';
        const timer = window.setTimeout(async () => {
            preview.transform(() => ({
                ...data,
                objectives: objectives.value.map((row) => ({
                    label: row.label || '—',
                    target: row.target || '—',
                })),
                roles: roles.value.map((row) => ({
                    ...row,
                    name: row.name || '—',
                })),
                project: data.project.trim() || '—',
                leader: data.leader.trim() || '—',
                objective: data.objective.trim() || '—',
                metric: data.metric.trim() || '—',
                tasks: data.tasks.map((task) => ({
                    ...task,
                    title: task.title.trim() || '—',
                })),
            }));

            try {
                const { elements, rows } = await preview.post(
                    previewPlan.url({ query: { entry: 1 } }),
                );

                if (current) {
                    sheet.value = elements;
                    forecastRows.value = rows;
                    renderedCount.value = data.tasks.length;
                    renderedDays.value = data.days;
                    status.value = '';
                }
            } catch {
                if (current) {
                    const message =
                        Object.values(preview.errors)[0] ||
                        'Edit a field to retry.';
                    status.value = 'Preview paused. ' + message;
                }
            }
        }, 220);
        cleanup(() => {
            current = false;
            window.clearTimeout(timer);
            preview.cancel();
        });
    },
    { deep: true },
);
const recoveryKey = 'studio-guest-blank-v1';
const recovered = ref(false);
const storageFailed = ref(false);
const invalidField = ref('');
const panelOpen = computed(
    () => editingColumn.value || editingRisk.value || editingForecast.value,
);
type BlankSheet = ReturnType<typeof form.data>;
type Recovery = { sheet: BlankSheet; focus: boolean; setup: boolean };

function validRecovery(copy: Recovery) {
    const data = copy.sheet;
    const text = (value: unknown) => typeof value === 'string';
    const numeric = (value: unknown) => value === '' || Number.isFinite(value);
    const dictionary = (value: unknown) =>
        !!value &&
        typeof value === 'object' &&
        !Array.isArray(value) &&
        Object.values(value).every(text);
    const list = <T,>(
        values: T[],
        limit: number,
        check: (row: T) => boolean,
        min = 1,
    ) =>
        Array.isArray(values) &&
        values.length >= min &&
        values.length <= limit &&
        values.every(check);

    return (
        typeof copy.focus === 'boolean' &&
        typeof copy.setup === 'boolean' &&
        Object.keys(data).every((key) => Object.hasOwn(form.data(), key)) &&
        [data.project, data.leader, data.metric, data.objective].every(text) &&
        numeric(data.days) &&
        numeric(data.target) &&
        list(
            data.roles,
            props.roleCapacity,
            (r) => text(r.code) && text(r.name),
        ) &&
        list(
            data.objectives,
            props.objectiveCapacity,
            (o) => text(o.label) && text(o.target),
        ) &&
        list(
            data.tasks,
            props.capacity,
            (t) =>
                text(t.title) &&
                numeric(t.start) &&
                numeric(t.end) &&
                list(t.key_results, props.objectiveCapacity, text) &&
                dictionary(t.raci),
        ) &&
        list(
            data.risks,
            props.riskCapacity,
            (r) =>
                [r.title, r.id, r.target_or_threshold, r.status].every(text) &&
                dictionary(r.raci) &&
                dictionary(r.objective_impact) &&
                (r.review_day === undefined || numeric(r.review_day)),
            0,
        ) &&
        dictionary(data.forecast.summary) &&
        dictionary(data.forecast.manual)
    );
}

function clearRecovery() {
    try {
        sessionStorage.removeItem(recoveryKey);
    } catch {
        storageFailed.value = true;
    }

    recovered.value = false;
}
watch(
    () =>
        stage.value === 'blank' && !drawing.value
            ? { sheet: form.data(), focus: props.focus, setup: showSetup.value }
            : null,
    (copy) => {
        if (!copy || form.processing) {
            return;
        }

        if (!form.isDirty) {
            clearRecovery();

            return;
        }

        try {
            sessionStorage.setItem(recoveryKey, JSON.stringify(copy));
            storageFailed.value = false;
        } catch {
            storageFailed.value = true;
        }
    },
    { deep: true, flush: 'post' },
);

function warnBeforeLeaving(event: BeforeUnloadEvent) {
    if (
        stage.value === 'blank' &&
        (panelOpen.value || (storageFailed.value && form.isDirty))
    ) {
        event.preventDefault();
        event.returnValue = true;
    }
}
function open() {
    showSetup.value = true;
    activeField.value = '';
    stage.value = 'home';
    modal.value?.showModal();
}
function leave(back = false) {
    if (
        stage.value === 'blank' &&
        (form.isDirty || panelOpen.value) &&
        !confirm(
            'Discard the unfinished sheet and its temporary copy? Your current plan will stay unchanged.',
        )
    ) {
        return;
    }

    close(back);
}
function close(back = false) {
    stage.value = 'home';
    clearRecovery();
    drawing.value = undefined;
    editingColumn.value = false;
    editingRisk.value = false;
    editingForecast.value = false;
    fieldEdit.value = undefined;
    entry.value = undefined;
    invalidField.value = '';

    if (!back) {
        modal.value?.close();
    }

    form.resetAndClearErrors();
    error.value = '';
}
defineExpose({ close });
onUnmounted(() =>
    window.removeEventListener('beforeunload', warnBeforeLeaving),
);
onMounted(() => {
    window.addEventListener('beforeunload', warnBeforeLeaving);
    let raw: string | null = null;

    try {
        raw = sessionStorage.getItem(recoveryKey);

        if (
            !raw &&
            !props.startBlank &&
            (props.edited || sessionStorage.getItem('studio-started'))
        ) {
            return;
        }

        sessionStorage.setItem('studio-started', '1');
    } catch {
        storageFailed.value = true;

        if (props.edited && !props.startBlank) {
            return;
        }
    }

    open();

    if (!raw) {
        if (props.startBlank) {
            stage.value = 'blank';
        }

        return;
    }

    try {
        const copy: Recovery = JSON.parse(raw);

        if (!validRecovery(copy)) {
            throw new Error('Invalid sheet');
        }

        Object.assign(form, copy.sheet);
        showSetup.value = copy.setup;
        setView(copy.focus);
        stage.value = 'blank';
        recovered.value = true;
    } catch {
        clearRecovery();
        error.value =
            'The unfinished sheet could not be read. Your current plan is unchanged.';
    }
});
function replace() {
    return (
        !props.edited ||
        confirm(
            'Replace the session plan and clear undo history? Save a local draft or export YAML first if you need a copy.',
        )
    );
}
async function submitSheet() {
    const element = setup.value;

    if (!element) {
        return;
    }

    invalidField.value = '';
    const invalid = element.querySelector<
        HTMLInputElement | HTMLTextAreaElement
    >('input:invalid, textarea:invalid');

    if (invalid) {
        const label = invalid.labels?.[0]?.textContent?.trim() ?? invalid.name;
        invalidField.value = label + ' — ' + invalid.validationMessage;

        if (!invalid.name.includes('.')) {
            magnification.value = 'Fit';
            await focusField(invalid.name);

            return;
        }

        showSetup.value = true;
        await nextTick();
    }

    element.requestSubmit();
}
function create() {
    invalidField.value = '';

    if (replace()) {
        form.transform((data) => ({
            ...data,
            objectives: objectives.value,
            roles: roles.value,
        })).post(createPlan.url(), {
            onSuccess: () => emit('created', true),
            onError: async () => {
                showSetup.value = true;
                await nextTick();
                setup.value
                    ?.querySelector('[role="alert"]')
                    ?.scrollIntoView({ block: 'nearest' });
            },
        });
    }
}
function example() {
    if (!replace()) {
        return;
    }

    loading.value = true;
    router.post(
        importYaml.url(),
        { yaml: props.starter },
        {
            onSuccess: () => emit('created', false),
            onError: (errors) => {
                error.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                loading.value = false;
            },
        },
    );
}
</script>
<template>
    <div>
        <button
            class="flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium text-teal-800 hover:bg-teal-50"
            :disabled="disabled"
            @click="open"
        >
            <Plus :size="15" /> New plan
        </button>
        <dialog
            ref="modal"
            aria-labelledby="start-title"
            :data-compact="compact && stage === 'blank'"
            class="m-auto max-h-[95dvh] max-w-[96vw] rounded-2xl bg-white text-sm text-slate-900 shadow-xl backdrop:bg-slate-100"
            :class="stage === 'blank' ? 'w-[1450px]' : 'w-[720px]'"
            @input="invalidField = ''"
            @keydown.stop
            @keydown.capture="rememberTrigger"
            @pointerdown.capture="triggerLabel = ''"
            @keydown.esc="
                if (drawing) {
                    $event.preventDefault();
                    cancelRange();
                }
            "
            @cancel.prevent="
                drawing
                    ? cancelRange()
                    : !form.processing && !loading && leave()
            "
        >
            <div
                class="flex items-center justify-between border-b border-slate-200 px-4 py-3 sm:px-6 sm:py-4"
            >
                <strong class="flex items-center gap-2 text-base"
                    ><FilePlus2 class="text-teal-700" /> OPPM Studio</strong
                >
                <button
                    :disabled="
                        loading ||
                        form.processing ||
                        editingColumn ||
                        editingRisk ||
                        editingForecast
                    "
                    class="text-slate-600 hover:underline"
                    @click="leave(stage !== 'home')"
                >
                    {{
                        stage !== 'home'
                            ? '← Back'
                            : edited
                              ? 'Return to plan'
                              : 'Continue to plan'
                    }}
                    <span v-if="stage === 'home'">→</span>
                </button>
            </div>
            <div class="p-3 sm:p-6">
                <div
                    class="mb-5 flex flex-wrap items-center justify-between gap-3"
                    :class="{
                        'sticky top-0 z-10 bg-white py-2': stage === 'blank',
                    }"
                >
                    <h1
                        id="start-title"
                        tabindex="-1"
                        autofocus
                        class="text-2xl font-semibold tracking-tight"
                        :class="{ 'sr-only': compact && stage === 'blank' }"
                    >
                        {{
                            stage === 'home'
                                ? 'Plan a project on one page'
                                : stage === 'blank'
                                  ? 'Start blank'
                                  : 'Open a plan'
                        }}
                    </h1>
                    <div class="setup-tools flex flex-wrap items-center gap-3">
                        <div class="flex rounded-lg bg-slate-100 p-1">
                            <button
                                v-for="mode in ['Paper', 'Focus']"
                                :key="mode"
                                class="rounded-md px-3 py-1 text-slate-600 aria-pressed:bg-white aria-pressed:text-teal-800 aria-pressed:shadow-sm"
                                :aria-pressed="focus === (mode === 'Focus')"
                                @click="setView(mode === 'Focus')"
                            >
                                {{ mode }}
                            </button>
                        </div>
                        <template v-if="stage === 'blank'">
                            <button
                                type="button"
                                aria-controls="setup-panel"
                                :aria-expanded="showSetup"
                                class="flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 font-medium text-slate-700 hover:bg-slate-50"
                                @click="showSetup = !showSetup"
                            >
                                <PanelRightClose
                                    v-if="showSetup"
                                    :size="16"
                                /><PanelRightOpen v-else :size="16" />
                                {{ showSetup ? 'Hide setup' : 'Show setup' }}
                            </button>
                            <button
                                v-if="!showSetup"
                                type="button"
                                class="rounded-lg bg-teal-800 px-4 py-2 font-semibold text-white hover:bg-teal-900"
                                :disabled="
                                    form.processing ||
                                    editingColumn ||
                                    editingRisk ||
                                    editingForecast
                                "
                                @click="submitSheet"
                            >
                                Create plan
                            </button>
                        </template>
                    </div>
                </div>
                <div
                    v-if="stage === 'blank'"
                    class="mb-2 text-center text-xs text-slate-600"
                >
                    <p v-if="storageFailed" role="alert" class="text-amber-900">
                        Temporary recovery unavailable. Keep this tab open until
                        you create the plan.
                    </p>
                    <p v-else-if="panelOpen" role="status">
                        Save this editor before refreshing. Only changes on the
                        sheet are recovered.
                    </p>
                    <p v-else-if="form.isDirty" role="status">
                        <strong v-if="recovered" class="text-teal-800"
                            >Unfinished sheet recovered. </strong
                        >Temporary copy in this tab · Create the plan before
                        closing the tab.
                    </p>
                    <p
                        v-if="invalidField"
                        role="alert"
                        class="mt-1 font-medium text-red-800"
                    >
                        {{ invalidField }}
                    </p>
                </div>
                <div v-if="stage === 'home'" class="choices">
                    <button :disabled="loading" @click="stage = 'blank'">
                        <FilePlus2 /><strong>Start blank</strong>Set a goal and
                        schedule your first task.
                    </button>
                    <button :disabled="loading" @click="emit('yaml', 'ai')">
                        <Sparkles /><strong>Create with AI</strong>Copy a prompt
                        for your AI, then paste its YAML here.
                    </button>
                    <button :disabled="loading" @click="stage = 'open'">
                        <FolderOpen /><strong>Open a plan</strong>Import YAML or
                        restore a local draft.
                    </button>
                    <button :disabled="loading" @click="example">
                        <LibraryBig /><strong>Explore an example</strong>Try the
                        Community Library project.
                    </button>
                </div>
                <div v-else-if="stage === 'open'" class="choices">
                    <button @click="emit('yaml', 'import')">
                        <strong>Import YAML</strong>Choose a file or paste a
                        plan.
                    </button>
                    <button @click="emit('local')">
                        <strong>Local draft</strong>Restore a plan saved in this
                        browser.
                    </button>
                </div>
                <div
                    v-else
                    class="grid items-start gap-6"
                    :class="
                        showSetup
                            ? 'lg:grid-cols-[minmax(0,1fr)_360px]'
                            : 'grid-cols-1'
                    "
                >
                    <div
                        class="min-w-0 rounded-xl bg-slate-100 p-2 sm:p-4"
                        :class="{ 'lg:sticky lg:top-16': showSetup }"
                    >
                        <div id="setup-editor"></div>
                        <div
                            v-if="compact"
                            class="mb-2 flex items-center gap-1 text-xs"
                        >
                            <button
                                v-for="level in [
                                    'Fit',
                                    'Enlarge',
                                    'Timeline',
                                ] as const"
                                :key="level"
                                type="button"
                                :disabled="level === 'Timeline' && !timeline"
                                :aria-pressed="magnification === level"
                                class="min-h-10 flex-1 rounded-lg font-semibold text-slate-700 disabled:opacity-40 aria-pressed:bg-teal-800 aria-pressed:text-white"
                                @click="magnify(level)"
                            >
                                {{ level }}
                            </button>
                        </div>
                        <div
                            ref="sheetArea"
                            :class="{
                                'max-h-[55dvh] overflow-auto overscroll-contain':
                                    compact && magnification === 'Enlarge',
                            }"
                        >
                            <p
                                id="schedule-keys"
                                class="mb-2 text-center text-xs text-slate-700"
                                :class="{ 'sr-only': compact }"
                            >
                                Tab to a field · Enter to edit · On a schedule,
                                ←/→ sets a single day, Shift + ←/→ adjusts the
                                end · Enter to keep · Esc to restore
                            </p>
                            <svg
                                role="group"
                                aria-label="Live OPPM preview"
                                :style="
                                    compact && magnification === 'Enlarge'
                                        ? {
                                              width: viewBox[2] * 2 + 'px',
                                              maxWidth: 'none',
                                          }
                                        : undefined
                                "
                                :viewBox="viewBox.join(' ')"
                                class="w-full bg-white whitespace-pre shadow-sm select-none"
                            >
                                <component
                                    :is="item.tag"
                                    v-for="(item, i) in sheet ?? elements"
                                    :key="i"
                                    v-bind="item.attrs"
                                >
                                    {{ item.text }}
                                </component>
                                <rect
                                    v-for="region in scheduleView
                                        ? []
                                        : regions"
                                    :key="region.field"
                                    :x="region.x"
                                    :y="region.y"
                                    :width="region.width"
                                    :height="region.height"
                                    class="region"
                                    :class="{
                                        selected: drawing
                                            ? region.field ===
                                              'task-' + drawing.row
                                            : activeField === region.field,
                                    }"
                                    role="button"
                                    tabindex="0"
                                    :aria-label="'Edit ' + region.label"
                                    @click="focusField(region.field)"
                                    @keydown.enter.prevent="
                                        focusField(region.field)
                                    "
                                    @keydown.space.prevent="
                                        focusField(region.field)
                                    "
                                >
                                    <title>Edit {{ region.label }}</title>
                                </rect>
                                <StudioSetupEditor
                                    v-if="fieldEdit"
                                    :key="fieldEdit.region.field"
                                    v-bind="editorBox"
                                    :label="fieldEdit.region.label"
                                    @done="finishField()"
                                >
                                    <input
                                        ref="fieldInput"
                                        v-model="form[fieldEdit.region.field]"
                                        :aria-label="
                                            'Inline ' + fieldEdit.region.label
                                        "
                                        :type="numericMax ? 'number' : 'text'"
                                        :min="numericMax ? 1 : undefined"
                                        :max="numericMax"
                                        :maxlength="fieldEdit.region.limit"
                                        :placeholder="fieldEdit.region.label"
                                        class="inline-editor"
                                        :class="{
                                            'dashboard-input':
                                                fieldEdit.region.field ===
                                                    'metric' ||
                                                fieldEdit.region.field ===
                                                    'target',
                                        }"
                                        @keydown.enter.prevent="finishField()"
                                        @keydown.esc.stop.prevent="
                                            finishField(true)
                                        "
                                        @blur="finishField()"
                                    />
                                </StudioSetupEditor>
                                <g v-if="timeline">
                                    <rect
                                        v-for="row in renderedCount"
                                        :key="row"
                                        x="350.25"
                                        :y="96.375 + (row - 1) * rowHeight"
                                        width="270"
                                        :height="rowHeight"
                                        role="button"
                                        tabindex="0"
                                        aria-describedby="schedule-keys"
                                        :aria-label="
                                            'Schedule task ' +
                                            row +
                                            ', ' +
                                            form.tasks[row - 1].title +
                                            ', days ' +
                                            form.tasks[row - 1].start +
                                            ' to ' +
                                            form.tasks[row - 1].end
                                        "
                                        :aria-pressed="drawing?.row === row"
                                        @keydown="scheduleKey($event, row - 1)"
                                        @blur="commitSchedule"
                                        class="cursor-crosshair touch-none fill-transparent hover:fill-teal-500/10"
                                        :class="{
                                            'pointer-events-none':
                                                compact &&
                                                magnification === 'Enlarge',
                                        }"
                                        @touchstart.prevent
                                        @pointerdown.prevent="
                                            beginRange($event, row - 1)
                                        "
                                        @pointermove="moveRange"
                                        @pointerup="finishRange"
                                        @pointercancel="cancelRange"
                                        @lostpointercapture="cancelRange"
                                    >
                                        <title>
                                            Drag to schedule Task {{ row }} or
                                            click for one day
                                        </title>
                                    </rect>
                                    <g
                                        v-if="drawing && range"
                                        pointer-events="none"
                                        :transform="
                                            'translate(350.25 ' +
                                            (96.375 + drawing.row * rowHeight) +
                                            ')'
                                        "
                                    >
                                        <rect
                                            x="-53"
                                            y=".5"
                                            width="52"
                                            :height="rowHeight - 1"
                                            fill="#ccfbf1"
                                        />
                                        <text
                                            x="-51"
                                            :y="rowHeight / 2 + 2.5"
                                            font-size="7.5"
                                            fill="#115e59"
                                        >
                                            {{
                                                range.start === range.end
                                                    ? 'Day ' + range.start
                                                    : 'Days ' +
                                                      range.start +
                                                      '–' +
                                                      range.end
                                            }}
                                        </text>
                                        <rect
                                            v-for="day in renderedDays"
                                            :key="day"
                                            :x="
                                                ((day - 1) * 270) / renderedDays
                                            "
                                            :width="270 / renderedDays"
                                            :height="rowHeight"
                                            stroke="#cbd5e1"
                                            stroke-width=".6"
                                            :fill="
                                                day >= range.start &&
                                                day <= range.end
                                                    ? '#99f6e4'
                                                    : 'white'
                                            "
                                        />
                                        <rect
                                            v-for="offset in range.end -
                                            range.start +
                                            1"
                                            :key="'day-' + offset"
                                            :x="
                                                ((range.start + offset - 1.5) *
                                                    270) /
                                                    renderedDays -
                                                2.5
                                            "
                                            :y="rowHeight / 2 - 2.5"
                                            width="5"
                                            height="5"
                                            fill="white"
                                            stroke="#0f766e"
                                        />
                                    </g>
                                </g>
                                <g
                                    v-if="
                                        !scheduleView &&
                                        !entry &&
                                        !drawing &&
                                        !form.processing &&
                                        (emptyIndex >= 0 ||
                                            (timeline &&
                                                renderedCount < capacity))
                                    "
                                    role="button"
                                    tabindex="0"
                                    aria-label="Enter task description"
                                    class="cursor-text fill-teal-50 stroke-teal-600 hover:fill-teal-100 focus:fill-teal-100"
                                    :transform="'translate(93 ' + entryY + ')'"
                                    @click="startTask()"
                                    @keydown.enter.prevent="startTask()"
                                    @keydown.space.prevent="startTask()"
                                >
                                    <rect
                                        width="257.25"
                                        :height="entryHeight"
                                        stroke-width=".7"
                                        stroke-dasharray="3 2"
                                    />
                                    <text
                                        x="9"
                                        y="12"
                                        font-size="9"
                                        font-weight="600"
                                        fill="#115e59"
                                        stroke="none"
                                    >
                                        {{
                                            emptyIndex >= 0
                                                ? '+ Describe task ' +
                                                  (emptyIndex + 1)
                                                : '+ Add task'
                                        }}
                                    </text>
                                </g>
                                <StudioSetupEditor
                                    v-if="entry"
                                    :label="'Task ' + (entry.index + 1)"
                                    @done="endTask()"
                                    x="93"
                                    :y="entryY"
                                    width="257.25"
                                    :height="entryHeight"
                                >
                                    <input
                                        ref="inlineInput"
                                        v-model="form.tasks[entry.index].title"
                                        aria-label="Task description"
                                        placeholder="Describe the task, then press Enter"
                                        maxlength="100"
                                        class="inline-editor"
                                        @keydown.enter.prevent="endTask()"
                                        @keydown.esc.stop.prevent="
                                            endTask(true)
                                        "
                                        @blur="endTask()"
                                    />
                                </StudioSetupEditor>
                                <StudioSetupAssignments
                                    v-if="
                                        timeline &&
                                        !scheduleView &&
                                        !drawing &&
                                        !editingColumn &&
                                        !editingRisk
                                    "
                                    :risks="form.risks"
                                    @impact="
                                        (row, id, value) => {
                                            const map =
                                                form.risks[row]
                                                    .objective_impact;
                                            if (value) map[id] = value;
                                            else delete map[id];
                                        }
                                    "
                                    :tasks="form.tasks"
                                    :objectives="objectives"
                                    :roles="roles"
                                    :height="rowHeight"
                                    @link="
                                        (row, links) =>
                                            (form.tasks[row].key_results =
                                                links)
                                    "
                                    @assign="assignRole"
                                    @message="status = $event"
                                />
                                <StudioSetupColumns
                                    v-if="!scheduleView && !editingRisk"
                                    v-model:editing="editingColumn"
                                    :objectives="objectives"
                                    :roles="roles"
                                    :objective-capacity="objectiveCapacity"
                                    :role-capacity="roleCapacity"
                                    @objective="setObjective"
                                    @role="setRole"
                                    @remove="removeColumn"
                                />
                                <StudioSetupRisks
                                    v-if="
                                        !scheduleView &&
                                        !editingColumn &&
                                        !drawing
                                    "
                                    v-model:editing="editingRisk"
                                    :risks="form.risks"
                                    :capacity="riskCapacity"
                                    :days="form.days"
                                    :first-role="form.roles[0].code"
                                    @save="
                                        (index, risk) =>
                                            (form.risks[index] = risk)
                                    "
                                    @remove="removeRisk"
                                />
                                <StudioSetupForecast
                                    v-if="
                                        !scheduleView &&
                                        !editingColumn &&
                                        !editingRisk &&
                                        !drawing
                                    "
                                    v-model="form.forecast"
                                    v-model:editing="editingForecast"
                                    :rows="forecastRows"
                                    :capacity="forecastCapacity"
                                />
                                <g v-if="scheduleView" pointer-events="none">
                                    <rect
                                        x="350.25"
                                        y="79"
                                        width="270"
                                        height="17"
                                        fill="#115e59"
                                    />
                                    <text
                                        v-for="day in renderedDays"
                                        :key="day"
                                        :x="
                                            350.25 +
                                            ((day - 0.5) * 270) / renderedDays
                                        "
                                        y="90.5"
                                        fill="white"
                                        text-anchor="middle"
                                        :font-size="renderedDays > 24 ? 5.5 : 8"
                                    >
                                        {{ renderedDays <= 10 ? 'D' : ''
                                        }}{{ day }}
                                    </text>
                                    <g v-if="rowHeight >= 29">
                                        <text
                                            v-for="(task, i) in form.tasks"
                                            :key="i"
                                            x="354"
                                            :y="106 + i * rowHeight"
                                            font-size="8"
                                            font-weight="600"
                                            fill="#134e4a"
                                        >
                                            {{ i + 1 }}.
                                            {{
                                                task.title.length > 44
                                                    ? task.title.slice(0, 42) +
                                                      '…'
                                                    : task.title ||
                                                      'Untitled task'
                                            }}
                                        </text>
                                    </g>
                                </g>
                            </svg>
                        </div>
                        <p
                            v-if="compact"
                            class="mt-2 text-center text-xs font-medium text-teal-800"
                        >
                            {{
                                magnification === 'Timeline'
                                    ? 'Drag across days to schedule. Tap once for a single day.'
                                    : magnification === 'Fit'
                                      ? 'Tap a cell to edit. Enlarge for a closer view.'
                                      : 'Swipe to move the sheet. Tap a cell to edit.'
                            }}
                        </p>
                        <p
                            v-if="omittedRisks.length && sheet && !status"
                            class="mt-2 text-center text-xs text-amber-800"
                        >
                            Four summary rows available. Risks outside this
                            summary: {{ omittedRisks.join(', ') }}.
                        </p>
                        <p
                            role="status"
                            class="mt-3 text-center text-xs text-slate-600"
                        >
                            {{
                                drawing && range
                                    ? 'Task ' +
                                      (drawing.row + 1) +
                                      ' · Day ' +
                                      range.start +
                                      ' to Day ' +
                                      range.end +
                                      (compact
                                          ? ' · Lift to set schedule.'
                                          : ' · Release to set schedule or press Esc to cancel.')
                                    : entry
                                      ? 'Drag across the timeline to schedule, or press Enter to keep the task. Escape cancels.'
                                      : status ||
                                        (fieldEdit
                                            ? 'Editing ' +
                                              fieldEdit.region.label +
                                              ' · Enter to keep, Escape to restore.'
                                            : '') ||
                                        (sheet
                                            ? form.risks.length
                                                ? 'Risk impacts cycle from direct (filled) to indirect (open) to none. Click a role cell to assign RACI.'
                                                : 'Click an objective cell to link a task, or a role cell to choose RACI. Open circles show assignments.'
                                            : 'Click the header, an empty task row, Measure or Target to type directly on the sheet.')
                            }}
                        </p>
                    </div>
                    <form
                        id="setup-panel"
                        v-show="showSetup"
                        aria-label="Plan setup"
                        :data-editing="fieldEdit?.region.field"
                        ref="setup"
                        @focusin="trackField"
                        @focusout="activeField = ''"
                        class="space-y-3"
                        @submit.prevent="create"
                    >
                        <label
                            >Project name<input
                                v-model="form.project"
                                name="project"
                                required
                                maxlength="64"
                                placeholder="Neighborhood Tree Day"
                        /></label>
                        <div class="grid grid-cols-[1fr_110px] gap-3">
                            <label
                                >Project leader<input
                                    v-model="form.leader"
                                    name="leader"
                                    required
                                    maxlength="24" /></label
                            ><label
                                >Days<input
                                    v-model.number="form.days"
                                    name="days"
                                    required
                                    type="number"
                                    min="1"
                                    :max="periodCapacity"
                            /></label>
                        </div>
                        <label
                            >Project objective<textarea
                                v-model="form.objective"
                                name="objective"
                                maxlength="180"
                                required
                                rows="2"
                                placeholder="What will success look like?"
                            />
                        </label>
                        <div class="grid grid-cols-[1fr_110px] gap-3">
                            <label
                                >Measure<input
                                    v-model="form.metric"
                                    name="metric"
                                    required
                                    maxlength="18"
                                    placeholder="Trees planted" /></label
                            ><label
                                >Target<input
                                    v-model.number="form.target"
                                    name="target"
                                    type="number"
                                    min="1"
                                    max="999999999"
                                    required
                            /></label>
                        </div>
                        <div
                            v-for="(task, i) in form.tasks"
                            :key="i"
                            class="flex items-end gap-2"
                            :class="{
                                'rounded-lg bg-teal-50 ring-2 ring-teal-600 ring-offset-2':
                                    drawing?.row === i,
                            }"
                        >
                            <label class="flex-1"
                                >Task {{ i + 1
                                }}<input
                                    v-model="task.title"
                                    :name="'task-' + i"
                                    required
                                    maxlength="100"
                            /></label>
                            <label class="w-16"
                                >Start day<input
                                    v-model.number="task.start"
                                    :name="'task-' + i + '.start'"
                                    required
                                    type="number"
                                    min="1"
                                    :max="form.days"
                            /></label>
                            <label class="w-16"
                                >End day<input
                                    v-model.number="task.end"
                                    :name="'task-' + i + '.end'"
                                    required
                                    type="number"
                                    :min="task.start"
                                    :max="form.days"
                            /></label>
                            <button
                                v-if="form.tasks.length > 1"
                                type="button"
                                :aria-label="'Remove task ' + (i + 1)"
                                class="py-2"
                                @click="form.tasks.splice(i, 1)"
                            >
                                ×
                            </button>
                        </div>
                        <button
                            v-if="form.tasks.length < capacity"
                            type="button"
                            class="font-medium text-teal-800"
                            @click="
                                form.tasks.push(newTask(form.roles[0].code))
                            "
                        >
                            + Add task
                        </button>
                        <p class="text-xs leading-5 text-slate-600">
                            New tasks start with the first objective and role.
                            Click the matrix cells to change assignments.
                        </p>
                        <p
                            v-if="form.hasErrors"
                            role="alert"
                            class="text-red-700"
                        >
                            {{ Object.values(form.errors).join(' ') }}
                        </p>
                        <button
                            class="w-full rounded-lg bg-teal-800 py-3 font-semibold text-white hover:bg-teal-900"
                            :disabled="
                                form.processing ||
                                editingColumn ||
                                editingRisk ||
                                editingForecast
                            "
                        >
                            Create plan
                        </button>
                    </form>
                </div>
                <p v-if="error" role="alert">{{ error }}</p>
                <div
                    class="mt-5 flex flex-wrap items-center gap-3 border-t border-slate-200 pt-4 text-slate-600"
                >
                    <Download :size="16" /> Download blank PDF
                    <a
                        v-for="size in ['A4', 'A3']"
                        :key="size"
                        class="rounded-md bg-teal-50 px-3 py-1.5 font-semibold text-teal-800 hover:underline"
                        :href="blankPdf.url({ query: { size, download: 1 } })"
                        download
                        >{{ size }}</a
                    >
                </div>
            </div>
        </dialog>
    </div>
</template>
<style scoped>
@reference "../../css/app.css";
dialog :deep([tabindex='0']:focus-visible) {
    outline: 2px solid #1d4ed8;
    outline-offset: -1px;
    fill: rgb(37 99 235 / 12%);
}

dialog[data-compact='true'] {
    @apply h-dvh max-h-dvh w-screen max-w-full rounded-none;
}
dialog[data-compact='true'] .setup-tools {
    @apply w-full justify-between gap-1;
}
dialog[data-compact='true'] .setup-tools button {
    @apply min-h-10 px-2 text-xs;
}
dialog[data-compact='true'] .setup-tools svg {
    @apply hidden sm:block;
}
#setup-editor:has(> *) {
    @apply fixed inset-0 z-30 flex items-center justify-center overflow-auto bg-slate-950/35 p-3;
}
#setup-editor :deep(> *) {
    @apply my-auto max-h-[90dvh] w-full max-w-sm overflow-auto rounded-xl bg-white p-4 text-sm leading-5 shadow-xl;
}
#setup-editor :deep(.grid:has(select)) {
    grid-template-columns: minmax(0, 1fr) 105px;
}
#setup-editor :deep(strong) {
    @apply text-base;
}
#setup-editor :deep(button) {
    @apply min-h-11 px-3 text-sm;
}
#setup-editor :deep(input),
#setup-editor :deep(textarea),
#setup-editor :deep(select) {
    @apply h-auto min-h-11 rounded-lg border border-slate-300 px-2 py-2 text-base;
}
input.inline-editor {
    @apply m-0 h-full rounded-none border-2 border-teal-700 bg-white px-2 py-0 text-[10px] outline-none;
}
input.dashboard-input {
    @apply px-0.5 text-[9px];
}
input.dashboard-input::-webkit-inner-spin-button {
    appearance: none;
}
form[data-editing='metric'] [name='metric'],
form[data-editing='target'] [name='target'],
form[data-editing='project'] [name='project'],
form[data-editing='leader'] [name='leader'],
form[data-editing='objective'] [name='objective'],
form[data-editing='days'] [name='days'] {
    @apply border-teal-600 bg-teal-50;
}
.region {
    @apply cursor-pointer fill-transparent;
}
.region:hover,
.region:focus-visible,
.region.selected {
    @apply fill-teal-500/10 stroke-teal-700 outline-none;
}
.region.selected {
    @apply fill-teal-500/15;
    stroke-width: 1.5;
}
.choices {
    @apply grid gap-3 sm:grid-cols-2;
}
.choices button {
    @apply rounded-xl border border-slate-200 p-5 text-left text-slate-600 hover:border-teal-600 hover:bg-teal-50;
}
.choices svg {
    @apply mb-3 text-teal-700;
}
.choices strong {
    @apply mb-1 block text-base font-semibold text-slate-900;
}
label {
    @apply block min-w-0 text-xs font-medium text-slate-700;
}
input,
textarea {
    @apply mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal focus:outline-teal-700;
}
</style>
