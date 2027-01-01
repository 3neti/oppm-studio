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
    direction: 'higher' | 'lower';
    definition: string;
    unit: string;
    inverse?: ScoreRow;
    verdict: string;
    label: string;
    role: Role;
    reading: number | null;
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
    definition = role === 'Work'
        ? 'Tasks with every scheduled square completed.'
        : 'Dashboard actual recorded at the selected cutoff.',
    lower = false,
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

    const favorable = gap !== null && (lower ? gap < 0 : gap > 0);
    const inverse = lower
        ? undefined
        : score(
              {
                  ...metric,
                  label: rate
                      ? 'Missed same-day replies'
                      : metric.label + ' still needed',
                  current: Math.max(
                      0,
                      (rate ? 100 : metric.target) - metric.current,
                  ),
                  target: rate ? 100 - metric.target : 0,
              },
              role,
              expected === null
                  ? null
                  : Math.max(0, (rate ? 100 : metric.target) - expected),
              observed,
              rate,
              rate
                  ? 'Share of qualified inquiries without a same-day reply. Calculated as 100% minus the same-day reply rate.'
                  : 'Final target minus the recorded actual, with a minimum of zero. Expected remaining uses the same calculation with the checkpoint.',
              true,
          );

    return {
        direction: lower ? 'lower' : 'higher',
        definition,
        unit: rate
            ? 'Percent · variance in percentage points'
            : metric.currency
              ? metric.currency_code || 'USD'
              : role === 'Work'
                ? 'Tasks'
                : 'Count',
        inverse,
        verdict:
            gap === null
                ? 'No comparison'
                : gap === 0
                  ? 'On target'
                  : favorable
                    ? 'Ahead'
                    : 'Behind',
        label: metric.label,
        role,
        reading: observed ? metric.current : null,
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
            true,
            false,
            'Cumulative paid orders since launch. The interim checkpoint applies only on Day 14.',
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
            'Qualified inquiries answered on the same day divided by the number of qualified inquiries in the sample.',
        ),
        score(
            { ...launch, label: 'Launch tasks' },
            'Work',
            day >= 7 ? launch.target : null,
            true,
            false,
            'Completed launch activities. All are due by Day 7.',
        ),
    ];
}
