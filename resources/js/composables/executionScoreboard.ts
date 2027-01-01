type Metric = {
    label: string;
    current: number;
    target: number;
    currency?: boolean;
    currency_code?: string;
};
type Checkpoint = { metric: string; period: number; target: number };
type Role = 'Outcome' | 'Lead' | 'Work' | 'Measure';
export type ScoreRow = {
    label: string;
    role: Role;
    actual: string;
    expected: string;
    variance: string;
    target: string;
    gap: number | null;
};

function score(
    metric: Metric,
    role: Role,
    expected: number | null,
    observed = true,
    rate = false,
): ScoreRow {
    const unit = metric.currency
        ? !metric.currency_code || metric.currency_code === 'USD'
            ? '$'
            : metric.currency_code + ' '
        : '';
    const value = (n: number) =>
        unit + n.toLocaleString('en-US') + (rate ? '%' : '');
    const gap =
        observed && expected !== null ? metric.current - expected : null;

    return {
        label: metric.label,
        role,
        actual: observed ? value(metric.current) : '—',
        expected: expected === null ? '—' : value(expected),
        target: value(metric.target),
        gap,
        variance:
            gap === null
                ? '—'
                : (gap < 0 ? '−' : gap > 0 ? '+' : '') +
                  (rate ? Math.abs(gap) + ' pp' : value(Math.abs(gap))),
    };
}

export function planScoreboard(plan: {
    dashboard: Metric[];
    day: number;
    days: number;
    outcome?: string;
    leads: string[];
    checks: Checkpoint[];
    complete: number;
    ends: number[];
}) {
    const rows = plan.dashboard.map((metric) => {
        const role =
            metric.label === plan.outcome
                ? 'Outcome'
                : plan.leads.includes(metric.label)
                  ? 'Lead'
                  : 'Measure';
        const due = plan.checks.filter(
            (c) => c.metric === metric.label && c.period === plan.day,
        );
        const expected =
            due.length === 1
                ? due[0].target
                : due.length === 0 && plan.day === plan.days
                  ? metric.target
                  : null;

        return score(metric, role, expected);
    });
    const rank = { Outcome: 0, Lead: 1, Measure: 2, Work: 3 };
    rows.sort((a, b) => rank[a.role] - rank[b.role]);

    if (plan.ends.length) {
        rows.push(
            score(
                {
                    label: 'Completed tasks',
                    current: plan.complete,
                    target: plan.ends.length,
                },
                'Work',
                plan.ends.filter((end) => end <= plan.day).length,
            ),
        );
    }

    return rows;
}

export function storeScoreboard(
    metrics: { current: number; target: number }[],
    day: 1 | 14 | 21,
    checkpoint: number,
    inquiries: number,
) {
    const [launch, replies, orders] = metrics;
    const percent = (n: number) => Math.round((n / inquiries) * 100);

    return [
        score(
            { ...orders, label: 'Paid orders' },
            'Outcome',
            day === 14 ? checkpoint : null,
        ),
        score(
            {
                label: 'Same-day replies',
                current: percent(replies.current),
                target: percent(replies.target),
            },
            'Lead',
            percent(replies.target),
            day !== 1,
            true,
        ),
        score(
            { ...launch, label: 'Launch tasks' },
            'Work',
            day >= 7 ? launch.target : null,
        ),
    ];
}
