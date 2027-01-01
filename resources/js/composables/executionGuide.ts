import type { GridData } from './useGridInspection';

export type ExecutionMapping = {
    wig?: string;
    leads?: string[];
    checkpoints?: { metric: string; period: number; target: number }[];
    outcome?: string;
    lead_metric?: string;
    lead_task?: number;
    checkpoint?: { metric: string; period: number; target: number };
    decision?: string;
};

type Region = {
    kind: 'task' | 'risk' | 'metric' | 'summary' | 'header';
    index: number;
};
type Plan = GridData & {
    execution: ExecutionMapping | null;
    taskKeys: number[];
    header: {
        project: string;
        objective: string;
        day: number;
        project_leader: string;
    };
    comparison: Record<
        string,
        { label: string; current: number | null; delta: number | null }[]
    >;
    currentStats: { complete: number };
};

export function executionGuide(plan: Plan) {
    const { dashboard, rows, risks, header, summary } = plan;
    const map = plan.execution ?? {};
    const period = (i: number) =>
        ((plan.periodDays ?? 1) > 1 ? 'Period ' : 'Day ') + i;
    const cutoff = period(header.day) + ' of ' + plan.days;
    const metric = (label?: string) =>
        dashboard.findIndex((m) => m.label === label);
    const value = (i: number, n: number) => {
        const m = dashboard[i];

        return (
            (m.currency
                ? !m.currency_code || m.currency_code === 'USD'
                    ? '$'
                    : m.currency_code + ' '
                : '') + n.toLocaleString('en-US')
        );
    };
    const score = (i: number) =>
        dashboard[i].label +
        ' · ' +
        value(i, dashboard[i].current) +
        ' / ' +
        value(i, dashboard[i].target);
    const region = (kind: Region['kind'], index = 0): Region => ({
        kind,
        index,
    });
    const outcome = metric(map.outcome),
        leads = (map.leads ?? [map.lead_metric])
            .map(metric)
            .filter((i) => i >= 0),
        lead = leads[0] ?? -1;
    const row = map.lead_task ? plan.taskKeys.indexOf(map.lead_task - 1) : -1;
    const activity = rows[row];
    const checks = (map.checkpoints ?? (map.checkpoint ? [map.checkpoint] : []))
        .filter((c) => metric(c.metric) >= 0 && c.period <= plan.days)
        .sort((a, b) => a.period - b.period);
    const checkpoints = checks.map((cp) => {
        const check = metric(cp.metric);

        return (
            cp.metric +
            ' · ' +
            value(check, dashboard[check].current) +
            ' now, target ' +
            value(check, cp.target) +
            ' by ' +
            period(cp.period)
        );
    });
    const checkpoint =
        checkpoints[checks.findIndex((c) => c.period >= header.day)] ??
        checkpoints.at(-1) ??
        '';
    const completed = rows.flatMap((t, i) =>
        t.completed_months.length === t.end_month - t.start_month + 1
            ? [region('task', i)]
            : [],
    );
    const status = risks.some((r) => r.status === 'immediate')
        ? 'immediate'
        : 'pending';
    const open = risks
        .flatMap((r, i) => (r.status === status ? [region('risk', i)] : []))
        .sort(
            (a, b) =>
                (risks[a.index].review_day ?? Infinity) -
                (risks[b.index].review_day ?? Infinity),
        );
    const priority = open.slice(0, 2);
    const owners = priority.map(({ index }) => {
        const r = risks[index];
        const names = (role: string) =>
            plan.roles
                .filter((x) => r.raci[x.code]?.includes(role))
                .map((x) => x.name)
                .join(', ') || 'unassigned';

        return (
            r.id +
            ' · ' +
            (r.review_day ? period(r.review_day) : 'Review date needed') +
            ' · Responsible — ' +
            names('R') +
            '. Accountable — ' +
            names('A') +
            '.'
        );
    });
    const progress =
        plan.currentStats.complete + ' of ' + rows.length + ' tasks complete';
    const stops = [
        {
            label: 'WIG',
            time: '0:00–0:30',
            headline:
                map.wig || (outcome >= 0 ? score(outcome) : header.objective),
            script: [
                header.project_leader,
                cutoff,
                map.wig || header.objective,
                outcome >= 0 ? score(outcome) : '',
            ].join(' · '),
            cue: 'What result defines success?',
            evidence: 'Project objective',
            regions: [region('header'), region('metric', outcome)],
        },
        {
            label: 'Scoreboard',
            time: '0:30–1:15',
            headline:
                checkpoint ||
                (outcome >= 0 ? score(outcome) : 'Current versus target'),
            script:
                [...dashboard.map((_, i) => score(i)), ...checkpoints].join(
                    '. ',
                ) || 'No metrics recorded.',
            cue: 'Which result needs attention at this review?',
            evidence: 'Dashboard · current / target',
            regions: dashboard.map((_, i) => region('metric', i)),
        },
        {
            label: 'Lead measures',
            time: '1:15–1:40',
            headline:
                lead >= 0
                    ? score(lead)
                    : (activity?.title ?? 'Choose a lead measure'),
            script: [
                lead >= 0
                    ? leads.map(score).join('. ')
                    : 'No lead metric assigned.',
                activity
                    ? 'Task ' +
                      (row + 1) +
                      ' · ' +
                      activity.completed_months.length +
                      ' of ' +
                      (activity.end_month - activity.start_month + 1) +
                      ' scheduled periods complete. This tracks activity only.'
                    : '',
                checkpoint,
            ]
                .filter(Boolean)
                .join(' '),
            cue: 'Which repeatable action could move the outcome?',
            evidence: activity
                ? 'Task ' + (row + 1)
                : lead >= 0
                  ? 'Dashboard'
                  : 'Review the work plan',
            regions: [
                region('task', row),
                ...Array.from(
                    new Set([...leads, ...checks.map((c) => metric(c.metric))]),
                ).map((i) => region('metric', i)),
            ],
        },
        {
            label: 'Execution',
            time: '1:40–2:00',
            headline: progress,
            script:
                progress +
                '. ' +
                rows.filter(
                    (t) =>
                        t.completed_months.length > 0 &&
                        t.completed_months.length <
                            t.end_month - t.start_month + 1,
                ).length +
                ' partially complete.',
            cue: 'How has completed work affected the outcome?',
            evidence: 'Timeline · completed rows',
            regions: completed.length
                ? completed
                : rows.map((_, i) => region('task', i)),
        },
        {
            label: 'Risks',
            time: '2:00–3:00',
            headline: open.length
                ? open.length +
                  ' ' +
                  (status === 'immediate'
                      ? 'requiring immediate attention'
                      : 'pending review')
                : 'No open risks recorded',
            script:
                priority
                    .map(
                        ({ index }) =>
                            risks[index].id + ' · ' + risks[index].title,
                    )
                    .join('. ') || 'Check for new blockers.',
            cue: 'Which risk threatens the next milestone?',
            evidence: 'Risk register · first two by review date',
            regions: priority,
        },
        {
            label: 'Accountability',
            time: '3:00–4:00',
            headline: priority.length
                ? 'Who acts and by when?'
                : 'Confirm the next review',
            script:
                owners.join(' ') || 'Agree on the next commitment and owner.',
            cue: 'Confirm each owner and review date.',
            evidence: 'Risk RACI · review dates',
            regions: priority,
        },
        {
            label: 'Forecast and decision',
            time: '4:00–5:00',
            headline: map.decision || 'What decision is needed today?',
            script:
                [
                    checkpoint ? checkpoint + '.' : '',
                    ...summary.slice(-2).map((s) => s.note || s.automatic),
                ]
                    .filter(Boolean)
                    .join(' ') || 'Confirm the forecast with the team.',
            cue: 'Record the decision and agree on the next check-in.',
            evidence: 'Summary & Forecast',
            regions: summary.map((_, i) => region('summary', i)).slice(-2),
        },
    ].map((stop) => ({
        ...stop,
        regions: stop.regions.filter((r) => r.index >= 0),
    }));
    const lessons = [0, 2, 1, 5].map((i) => {
        const {
            headline: score,
            script: detail,
            evidence,
            cue: question,
            regions,
        } = stops[i];

        return { score, detail, evidence, question, regions };
    });

    const immediate = risks.filter((r) => r.status === 'immediate');
    const goals = checks.map((c) => ({ ...c, index: metric(c.metric) }));

    if (
        outcome >= 0 &&
        !goals.some(
            (g) =>
                g.index === outcome &&
                g.period === plan.days &&
                g.target === dashboard[outcome].target,
        )
    ) {
        goals.push({
            metric: dashboard[outcome].label,
            period: plan.days,
            target: dashboard[outcome].target,
            index: outcome,
        });
    }

    const unmet = goals.filter((g) => dashboard[g.index].current < g.target);
    const late = unmet.some((g) => g.period < header.day);
    const due = unmet.some((g) => g.period === header.day);
    const complete =
        outcome >= 0 && dashboard[outcome].current >= dashboard[outcome].target;
    const missing =
        outcome < 0 ||
        leads.length !== (map.leads?.length ?? Number(!!map.lead_metric)) ||
        checks.length !== (map.checkpoints?.length ?? Number(!!map.checkpoint));
    const movement = leads.map((i) => {
        const m = dashboard[i];
        const delta = plan.comparison.Dashboard?.find(
            (r) => r.label === m.label && r.current === m.current,
        )?.delta;
        const change =
            delta == null
                ? 'No baseline'
                : delta === 0
                  ? 'Unchanged'
                  : (delta > 0 ? '+' : '−') + value(i, Math.abs(delta));

        return {
            text:
                m.label +
                ' · ' +
                value(i, m.current) +
                ' · ' +
                change +
                (delta == null ? '' : ' since baseline'),
            falling: delta != null && delta < 0,
        };
    });
    const warning = immediate.length > 0 || movement.some((m) => m.falling);
    function assessment() {
        if (late) {
            return { label: 'Overdue', tone: 'red' };
        }

        if (due) {
            return {
                label:
                    (plan.periodDays ?? 1) > 1
                        ? 'Due this period'
                        : 'Due today',
                tone: 'amber',
            };
        }

        if (warning) {
            return { label: 'Needs attention', tone: 'amber' };
        }

        if (missing) {
            return { label: 'Check setup', tone: 'gray' };
        }

        if (complete && !unmet.length) {
            return { label: 'Goal reached', tone: 'green' };
        }

        return {
            label: checks.length ? 'Monitoring' : 'No checkpoints',
            tone: 'blue',
        };
    }
    const health = {
        ...assessment(),
        rows: [
            {
                label: 'WIG',
                lines: [
                    outcome < 0
                        ? 'Choose an outcome in Edit map.'
                        : score(outcome) +
                          ' · ' +
                          (complete ? 'Target met' : 'by ' + period(plan.days)),
                ],
            },
            {
                label: 'Lead measures',
                lines: movement.length
                    ? movement.map((m) => m.text)
                    : ['Choose a lead metric in Edit map.'],
            },
            {
                label: 'Checkpoints',
                lines: checks.length
                    ? checks.map((c) => {
                          const index = metric(c.metric);
                          const gap = c.target - dashboard[index].current;
                          const left = c.period - header.day;
                          const state =
                              gap <= 0
                                  ? 'Met'
                                  : left < 0
                                    ? 'Overdue'
                                    : left === 0
                                      ? 'Due now'
                                      : left +
                                        ' ' +
                                        ((plan.periodDays ?? 1) > 1
                                            ? 'period'
                                            : 'day') +
                                        (left === 1 ? '' : 's') +
                                        ' left';

                          return (
                              c.metric +
                              ' · ' +
                              value(index, dashboard[index].current) +
                              ' / ' +
                              value(index, c.target) +
                              ' by ' +
                              period(c.period) +
                              ' · ' +
                              state
                          );
                      })
                    : ['No checkpoint assigned.'],
            },
            {
                label: 'Immediate risks',
                lines: immediate.length
                    ? priority
                          .map(({ index }) => {
                              const r = risks[index];

                              return (
                                  r.id +
                                  ' · ' +
                                  r.title +
                                  (r.review_day
                                      ? ' · ' + period(r.review_day)
                                      : '')
                              );
                          })
                          .concat(
                              immediate.length > 2
                                  ? ['+' + (immediate.length - 2) + ' more']
                                  : [],
                          )
                    : ['None recorded.'],
            },
        ],
    };

    return {
        project: header.project,
        cutoff,
        stops,
        lessons,
        health,
        scoreboard: {
            dashboard,
            day: header.day,
            days: plan.days,
            outcome: map.outcome,
            leads: leads.map((i) => dashboard[i].label),
            checks,
            complete: plan.currentStats.complete,
            periodDays: plan.periodDays ?? 1,
            ends: rows.map((t) => t.end_month),
        },
    };
}
