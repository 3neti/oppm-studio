import { assignmentWarnings } from '@/composables/raci';
import type { GridData } from '@/composables/useGridInspection';

export type HealthFinding = {
    kind: 'task' | 'risk' | 'objective' | 'forecast';
    index: number;
    label: string;
    title: string;
    reason: string;
};

export function planHealth(plan: GridData) {
    const warnings: HealthFinding[] = [];
    const urgent: HealthFinding[] = [];
    function dateWarning(text: string) {
        const day = Array.from(text.matchAll(/\bday\s+(\d+)\b/gi), (match) =>
            Number(match[1]),
        ).find((day) => day < 1 || day > plan.days);

        return day === undefined
            ? ''
            : 'Review Day ' + day + ' outside the ' + plan.days + '-day plan.';
    }
    plan.rows.forEach((task, index) => {
        const problems = assignmentWarnings(task.raci);

        if (!task.key_results.length) {
            problems.push('Link this task to an objective.');
        }

        if (problems.length) {
            warnings.push({
                kind: 'task',
                index,
                label: 'Task ' + (index + 1),
                title: task.title,
                reason: problems.join(' '),
            });
        }
    });
    plan.risks.forEach((risk, index) => {
        const item = {
            kind: 'risk' as const,
            index,
            label: 'Risk ' + risk.id,
            title: risk.title,
        };
        const problems = assignmentWarnings(risk.raci);

        if (!Object.values(risk.objective_impact).some(Boolean)) {
            problems.push('Review which objectives this risk affects.');
        }

        const date = dateWarning(risk.target_or_threshold);

        if (date) {
            problems.push(date);
        }

        if (problems.length) {
            warnings.push({ ...item, reason: problems.join(' ') });
        }

        if (risk.status === 'immediate') {
            urgent.push({ ...item, reason: risk.target_or_threshold });
        }
    });
    plan.groups.forEach((group, index) => {
        if (!plan.rows.some((task) => task.key_results.includes(group.id))) {
            warnings.push({
                kind: 'objective',
                index,
                label: group.id,
                title: group.short_label,
                reason: 'No task serves this objective.',
            });
        }
    });
    plan.summary.forEach((entry, index) => {
        const reason = dateWarning(entry.note);

        if (reason) {
            warnings.push({
                kind: 'forecast',
                index,
                label: 'Forecast',
                title: entry.heading,
                reason,
            });
        }
    });

    return { warnings, urgent };
}
