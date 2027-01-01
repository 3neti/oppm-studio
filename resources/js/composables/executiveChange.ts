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
    scoreboard: { label: string; target: number }[] = [],
) {
    const spoken: string[] = [];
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
        spoken.push(
            completed.delta > 0
                ? `We completed ${n} more ${n === 1 ? 'task' : 'tasks'}, bringing the total to ${completed.current}.`
                : `The completed task count fell from ${completed.baseline} to ${completed.current}.`,
        );
    }

    for (const row of report.metrics.Dashboard ?? []) {
        if (!row.delta || row.baseline === null || row.current === null) {
            continue;
        }

        const delta = amount(row, Math.abs(row.delta));
        const current = amount(row, row.current);

        if (publicFacts.length < 4) {
            publicFacts.push(
                row.label + ' ' + (row.delta > 0 ? '+' : '−') + delta,
            );
        }

        const target = scoreboard.find(
            (metric) => metric.label === row.label,
        )?.target;
        const qualified = /^qualified (.+)$/i.exec(row.label);

        if (
            row.delta > 0 &&
            /^total received$/i.test(row.label) &&
            row.unit !== 'count'
        ) {
            spoken.push(
                `We received another ${delta}, bringing funding to ${current}${target ? ' of ' + amount(row, target) : ''}.`,
            );
        } else if (qualified && target && row.unit === 'count') {
            spoken.push(
                `${current} of ${target} ${qualified[1]} now qualify, ${row.delta > 0 ? 'up' : 'down'} from ${row.baseline}.`,
            );
        } else {
            spoken.push(
                `${row.label} ${row.delta > 0 ? 'rose' : 'fell'} ${row.unit === 'count' ? 'from ' + amount(row, row.baseline) : 'by ' + delta} to ${current}.`,
            );
        }
    }

    if (report.resolvedRisks.length) {
        spoken.push(
            'We closed the risk concerning ' +
                report.resolvedRisks[0]
                    .replace(/^[A-Z](?=[a-z])/, (s) => s.toLowerCase())
                    .replace(/[.]$/, '') +
                '.',
        );
    }

    const risks = report.immediateRisks;

    if (risks.length) {
        const title = risks[0].replace(/[.]$/, '');
        spoken.push(
            / unresolved$/i.test(title)
                ? title.replace(/ unresolved$/i, ' remains unresolved.')
                : 'The most urgent issue is “' + title + '”.',
        );
    }

    if (!spoken.length) {
        spoken.push(
            report.sheetChanged
                ? 'Review the changes in the meeting comparison.'
                : 'The OPPM was unchanged.',
        );
    }

    const accountability = report.actions.map(
        (row) =>
            `${row.change} · ${row.owner} · ${row.action.replace(/[.]$/, '')} · Due ${row.due}`,
    );

    return {
        period: start + ' → ' + end + (reconstructed ? ' · Reconstructed' : ''),
        audience: publicFacts.join('   ·   '),
        script: spoken.join(' '),
        accountability,
    };
}
