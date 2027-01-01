import type { WeeklyReview } from '../components/ExecutionReview.vue';
import type { ScoreRow } from './executionScoreboard';

type Check = { metric: string; period: number; target: number };
type Reading = Pick<WeeklyReview, 'cutoff' | 'scoreboard'>;
export type ExceptionItem = {
    kind:
        | 'Intervention'
        | 'Missing evidence'
        | 'Overdue checkpoint'
        | 'Forecast risk'
        | 'Recovered'
        | 'Met';
    label: string;
    detail: string;
};
export function executionExceptions(
    rows: ScoreRow[],
    day: number,
    checks: Check[],
    history: Reading[],
    periodDays = 1,
) {
    const items: ExceptionItem[] = [];
    const date = (n: number) => (periodDays > 1 ? 'Period ' : 'Day ') + n;

    for (const check of checks) {
        if (check.period >= day) {
continue;
}

        const row = rows.find((r) => r.label === check.metric);
        const due = date(check.period);
        const reading = history
            .slice()
            .reverse()
            .find((r) => r.cutoff === due)
            ?.scoreboard.find((m) => m.label === check.metric);
        const label = check.metric + ' · ' + due;

        if (!reading) {
            items.push({
                kind: 'Missing evidence',
                label,
                detail:
                    'No reading for the checkpoint target of ' +
                    check.target +
                    '. Verify the dated result before closing the review.',
            });
            continue;
        }

        const met = reading.current >= check.target;
        const recovered = !met && (row?.reading ?? -Infinity) >= check.target;
        items.push({
            kind: met ? 'Met' : recovered ? 'Recovered' : 'Overdue checkpoint',
            label,
            detail:
                reading.current +
                ' of ' +
                check.target +
                ' at the checkpoint. ' +
                (met
                    ? 'Target met on time.'
                    : recovered
                      ? 'The latest reading has since reached that threshold.'
                      : 'Agree a recovery date and owner.'),
        });
    }

    for (const row of rows) {
        if (row.actual === '—') {
items.push({
                kind: 'Missing evidence',
                label: row.label,
                detail: 'No sample yet. Record the first observation before assessing performance.',
            });
} else if (row.verdict === 'Behind') {
items.push({
                kind: 'Intervention',
                label: row.label,
                detail:
                    row.actual +
                    ' vs ' +
                    row.expected +
                    ' expected (' +
                    row.variance +
                    '). ' +
                    (row.role === 'Work'
                        ? 'Review unfinished work.'
                        : 'Agree a corrective action and owner.'),
            });
}
    }

    return items;
}
