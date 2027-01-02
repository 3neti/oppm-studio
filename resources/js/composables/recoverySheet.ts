import type { trackRecovery } from './engineeringForecast';

export type RecoveryMark = {
    x: number;
    y: number;
    w: number;
    h: number;
    fill: string;
    text?: string;
    size?: number;
};
const fmt = (n: number) => Number(n.toFixed(2));
export function recoverySheet(
    tracking: ReturnType<typeof trackRecovery>,
    rows: number,
    summaryRows: number,
) {
    const marks: RecoveryMark[] = [];

    if (!tracking) {
        return marks;
    }

    const {
        latest,
        baseline,
        phases,
        approval,
        complete,
        updated,
        savings,
        target,
    } = tracking;
    const positive =
        updated && latest.demo === 24 && latest.actual + latest.remaining <= 15;
    const ink = positive ? '#075e52' : '#893608';
    const tint = positive ? '#dcf5ee' : '#fff0d8';
    function strip(
        x: number,
        y: number,
        w: number,
        h: number,
        text: string,
        size: number,
    ) {
        marks.push(
            { x, y, w, h, fill: tint },
            {
                x: x + 2,
                y: y + h / 2 + size * 0.34,
                w: w - 4,
                h: 0,
                fill: ink,
                text,
                size: Math.min(size, (w - 4) / (text.length * 0.58)),
            },
        );
    }
    const pitch = 214.5 / rows;
    const mid = (row: number) => 96.375 + (row - 0.5) * pitch;
    const height = Math.min(11, pitch - 1.5);

    for (const i of [0, 1]) {
        const owner =
            approval.owners[i].match(/\(([A-Za-z0-9]+)\)$/)?.[1] ??
            (i ? 'Evidence' : 'Design');
        const split = phases
            .map(
                (p) =>
                    'M' +
                    p.month +
                    ' ' +
                    fmt(i ? p.docs : p.dev) +
                    '/' +
                    (p.actual ? fmt(p.actual[i]) : '-'),
            )
            .join('   ');
        const detail =
            phases.length <= 3
                ? split
                : 'M' +
                  phases[0].month +
                  '-' +
                  phases.at(-1)!.month +
                  ' total ' +
                  fmt(phases.reduce((s, p) => s + (i ? p.docs : p.dev), 0)) +
                  '/' +
                  fmt(
                      Number(latest.entries[i].actual) -
                          Number(baseline.entries[i].actual),
                  ) +
                  ' to date';
        strip(
            479,
            mid(7 + i) - height / 2,
            137,
            height,
            owner + '  Approved/actual  ' + detail,
            6.7,
        );
    }

    strip(
        355,
        mid(14) - height / 2,
        162,
        height,
        'Demo outlook   M' +
            baseline.demo +
            ' to M' +
            latest.demo +
            '   |   Target M24',
        7,
    );
    strip(267, 463, 79, 10, 'Effort   ' + fmt(latest.actual) + ' / 15 EM', 7);
    marks.push(
        { x: 267, y: 474, w: 79, h: 3, fill: '#d1d5db' },
        {
            x: 267,
            y: 474,
            w: 79 * Math.min(1, latest.actual / 15),
            h: 3,
            fill: ink,
        },
    );
    const summary =
        'M' +
        latest.month +
        ' engineering report   |   ' +
        tracking.status +
        '   |   ' +
        fmt(latest.remaining) +
        ' EM left   |   ' +
        (updated
            ? (complete ? 'Reported' : 'Estimated') +
              ' savings ' +
              fmt(savings) +
              '/' +
              fmt(target) +
              ' EM'
            : 'Awaiting evidence') +
        '   |   EM = engineer-months   |   Review and clearance required';

    if (summaryRows < 4) {
        strip(94, 559.4, 620, 8.4, summary, 7.5);
    } else {
        strip(
            355,
            mid(13) - height / 2,
            154,
            height,
            'M' +
                latest.month +
                ' actual ' +
                fmt(latest.actual) +
                ' EM   |   ' +
                fmt(latest.remaining) +
                ' EM left',
            7,
        );
    }

    return marks;
}
