import type { GridData } from './useGridInspection';

export function engineeringPlan(rows: GridData['rows']) {
    const tasks = rows.slice(6, 14);
    const dates = [
        [9, 14],
        [13, 16],
        [17, 18],
        [19, 20],
        [18, 20],
        [21, 22],
        [23, 23],
        [24, 24],
    ];

    if (
        tasks.length !== 8 ||
        tasks.some(
            (task, i) =>
                task.start_month !== dates[i][0] ||
                task.end_month !== dates[i][1],
        ) ||
        tasks[7].title !== 'Demonstrate the prototype only if cleared'
    ) {
        return null;
    }

    const plan = tasks.slice(0, 2).map((task) => {
        const monthly = Array<number>(17).fill(0);

        for (const match of task.tor_references
            .join(' ')
            .matchAll(/M(\d+)–(\d+) · (\d+(?:\.\d+)?) FTE/g)) {
            const start = Number(match[1]),
                end = Number(match[2]);

            if (start >= task.start_month && end <= task.end_month) {
                monthly.fill(Number(match[3]), start, end + 1);
            }
        }

        return monthly;
    });

    if (
        tasks
            .slice(0, 2)
            .some(
                (t, i) =>
                    t.raci.EN !== 'R' ||
                    plan[i].reduce((a, b) => a + b, 0) !== [9, 6][i],
            ) ||
        plan[0].some((v, i) => v + plan[1][i] > 2)
    ) {
        return null;
    }

    return plan;
}

export type EffortEntry = {
    actual: number | string;
    remaining: number | string;
};
export function forecastEngineering(
    plan: number[][],
    month: number,
    entries: EffortEntry[],
) {
    const planned = plan.map((row) =>
        row.slice(0, month + 1).reduce((a, b) => a + b, 0),
    );
    const valid =
        entries.length === 2 &&
        entries.every((e) =>
            [e.actual, e.remaining].every(
                (n) => typeof n === 'number' && Number.isFinite(n) && n >= 0,
            ),
        );

    if (!valid || month < 9 || month > 16 || !Number.isInteger(month)) {
        return { planned };
    }

    const actual = Number(entries[0].actual) + Number(entries[1].actual);
    const development = Number(entries[0].remaining),
        evidence = Number(entries[1].remaining);
    const remaining = development + evidence;
    const capacity = (16 - month) * 2;
    // The evidence team cannot draw on capacity before M13.
    const finish = Math.max(
        month + Math.ceil(remaining / 2),
        evidence ? Math.max(12, month) + Math.ceil(evidence / 2) : month,
    );
    const demo = 24 + Math.max(0, finish - 16);

    return {
        planned,
        result: {
            actual,
            remaining,
            capacity,
            demo,
            finish,
            developmentLate: development > Math.max(0, 14 - month) * 2,
            overCapacity:
                actual > (month - 8) * 2 ||
                Number(entries[1].actual) > Math.max(0, month - 12) * 2,
            variance: actual - planned[0] - planned[1],
            effortDelta: actual + remaining - 15,
        },
    };
}

export type RecoveryApproval = {
    owners: string[];
    savings: number[];
    basis: string;
    approvedAt: string;
};
export type MonthlyReport = {
    approval?: RecoveryApproval;
    month: number;
    entries: EffortEntry[];
    planned: number;
    actual: number;
    remaining: number;
    demo: number;
};

export function recordEffort(
    plan: number[][],
    history: MonthlyReport[],
    month: number,
    entries: EffortEntry[],
) {
    const { planned, result } = forecastEngineering(plan, month, entries);

    if (!result || result.overCapacity) {
        throw new Error('Check all entries and the two-engineer capacity.');
    }

    if (history.some((r) => r.month === month && r.approval)) {
        throw new Error(
            'Withdraw the recovery before correcting its baseline.',
        );
    }

    const report = {
        month,
        entries: entries.map((e) => ({ ...e })),
        planned: planned[0] + planned[1],
        actual: result.actual,
        remaining: result.remaining,
        demo: result.demo,
    };
    const reports = [...history.filter((r) => r.month !== month), report].sort(
        (a, b) => a.month - b.month,
    );

    for (let i = 1; i < reports.length; i++) {
        const previous = reports[i - 1],
            current = reports[i];

        if (
            current.entries.some(
                (e, j) => Number(e.actual) < Number(previous.entries[j].actual),
            ) ||
            current.actual - previous.actual >
                2 * (current.month - previous.month) + 1e-9
        ) {
            throw new Error(
                `Check M${previous.month}–M${current.month}. Cumulative actuals cannot fall or exceed two engineers per month.`,
            );
        }
    }

    return reports;
}

export function recoveryPlan(
    month: number,
    entries: EffortEntry[],
    savings: (string | number)[],
) {
    if (
        savings.length !== 2 ||
        savings.some(
            (n, i) =>
                typeof n !== 'number' ||
                !Number.isFinite(n) ||
                n < 0 ||
                n > Number(entries[i].remaining),
        )
    ) {
        return null;
    }

    const work = entries.map(
        (e, i) => Number(e.remaining) - Number(savings[i]),
    );
    const total = work[0] + work[1];
    const effort =
        Number(entries[0].actual) + Number(entries[1].actual) + total;
    const gap = Math.max(
        0,
        total - 2 * (16 - month),
        work[1] - 2 * (16 - Math.max(12, month)),
        effort - 15,
    );
    const split = [];

    for (let m = month + 1; m <= 16; m++) {
        const dev = Math.min(2, work[0]);
        const docs = m < 13 ? 0 : Math.min(2 - dev, work[1]);
        work[0] -= dev;
        work[1] -= docs;
        split.push({ month: m, dev, docs });
    }

    return { gap, effort, split, feasible: gap < 1e-9 };
}

export function approveRecovery(
    history: MonthlyReport[],
    month: number,
    entries: EffortEntry[],
    savings: (number | string)[],
    owners: string[],
    basis: string,
) {
    const baseline = history.at(-1);

    if (
        !baseline ||
        baseline.month !== month ||
        month >= 16 ||
        history.some((r) => r.approval) ||
        JSON.stringify(baseline.entries) !== JSON.stringify(entries)
    ) {
        throw new Error(
            'Open the latest saved report before approving a recovery.',
        );
    }

    const trial = recoveryPlan(month, baseline.entries, savings);

    if (
        !trial?.feasible ||
        (baseline.demo <= 24 && baseline.actual + baseline.remaining <= 15)
    ) {
        throw new Error(
            'Choose a feasible recovery for a forecast that needs intervention.',
        );
    }

    if (owners.length !== 2 || owners.some((o) => !o.trim()) || !basis.trim()) {
        throw new Error(
            'Assign both owners and record how the savings will be verified.',
        );
    }

    const approval = {
        owners: [...owners],
        basis: basis.trim(),
        savings: savings.map(Number),
        approvedAt: new Date().toISOString(),
    };

    return [...history.slice(0, -1), { ...baseline, approval }];
}

export function trackRecovery(history: MonthlyReport[]) {
    const baseline = history.find((r) => r.approval);
    const latest = history.at(-1);

    if (!baseline?.approval || !latest) {
        return null;
    }

    const approval = baseline.approval;
    const trial = recoveryPlan(
        baseline.month,
        baseline.entries,
        approval.savings,
    );

    if (!trial?.feasible) {
        return null;
    }

    const phases = trial.split.map((phase) => {
        const current = history.find((r) => r.month === phase.month);
        const previous = history.find((r) => r.month === phase.month - 1);
        const actual =
            current && previous
                ? current.entries.map(
                      (e, i) =>
                          Number(e.actual) - Number(previous.entries[i].actual),
                  )
                : null;

        return { ...phase, actual, demo: current?.demo };
    });
    const updated = latest.month > baseline.month;
    const total = latest.actual + latest.remaining;
    const savings = baseline.actual + baseline.remaining - total;
    const complete = updated && latest.remaining === 0;
    const status = !updated
        ? 'Awaiting first follow-up'
        : latest.demo > 24
          ? 'Month 24 still at risk'
          : total > 15
            ? 'Review effort overrun'
            : complete
              ? 'Engineering complete · M24 within reach'
              : 'M24 back on forecast';

    return {
        baseline,
        approval,
        latest,
        phases,
        updated,
        complete,
        status,
        savings,
        target: baseline.actual + baseline.remaining - trial.effort,
    };
}
