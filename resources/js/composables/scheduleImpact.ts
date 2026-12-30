import type { GridData } from '@/composables/useGridInspection';

type Task = GridData['rows'][number];

export function scheduleImpact(
    task: Task,
    duration: number,
    objectives = task.key_results,
) {
    const original = task.end_month - task.start_month + 1;
    const recorded = task.completed_months.length;
    const wasComplete = !task.on_hold && recorded === original;
    const complete = !task.on_hold && recorded === duration;
    const transition =
        wasComplete === complete ? null : complete ? 'complete' : 'reopen';
    const filled = complete ? objectives : [];

    return {
        original,
        recorded,
        transition,
        fill: filled.filter((id) => !task.completed_key_results.includes(id)),
        reopen: task.completed_key_results.filter(
            (id) => objectives.includes(id) && !filled.includes(id),
        ),
    };
}
