import type { Comparison, Metric } from './meetingReport';

function amount(row: Metric, value: number) {
    const n = value.toLocaleString('en-US');

    return row.unit === 'count'
        ? n
        : row.unit === 'usd'
          ? '$' + n
          : row.unit.toUpperCase() + ' ' + n;
}

export function executiveChange(
    report: Comparison,
    start: string,
    end: string,
    reconstructed: boolean,
) {
    const publicFacts: string[] = [];
    const completed = report.metrics.Progress?.find(
        (row) => row.label === 'Completed tasks',
    );

    if (completed?.delta && completed.current !== null) {
        const n = Math.abs(completed.delta);
        publicFacts.push(
            (completed.delta > 0 ? '+' : '−') +
                n +
                ' completed ' +
                (n === 1 ? 'task' : 'tasks'),
        );
    }

    for (const row of report.metrics.Dashboard ?? []) {
        if (!row.delta || row.baseline === null || row.current === null) {
            continue;
        }

        const delta = amount(row, Math.abs(row.delta));

        if (publicFacts.length < 4) {
            publicFacts.push(
                row.label + ' ' + (row.delta > 0 ? '+' : '−') + delta,
            );
        }
    }

    const accountability = report.actions.map(
        (row) =>
            `${row.change} · ${row.owner} · ${row.action.replace(/[.]$/, '')} · Due ${row.due}`,
    );

    return {
        period: start + ' → ' + end + (reconstructed ? ' · Reconstructed' : ''),
        audience: publicFacts.join('   ·   '),
        script: report.script,
        accountability,
    };
}
