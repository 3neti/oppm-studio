import type { WeeklyReview } from '@/components/ExecutionReview.vue';
import type { boardFollowUp } from './decisionRegister';
import type { executionGuide, ExecutionMapping } from './executionGuide';
import type { GridData } from './useGridInspection';

type Plan = Pick<GridData, 'dashboard' | 'risks' | 'periodDays' | 'rows'> & {
    weeklyReviews: WeeklyReview[];
    execution: ExecutionMapping | null;
    header: { day: number; objective: string };
    currentStats: { complete: number };
};
type Metric = Plan['dashboard'][number];
type Guide = ReturnType<typeof executionGuide>;

function unit(m: Metric) {
    return m.currency ? (m.currency_code ?? 'USD') : '';
}
function amount(m: Metric, n: number) {
    const code = unit(m);

    return (
        (code === 'USD' ? '$' : code ? code + ' ' : '') +
        n.toLocaleString('en-US')
    );
}
function match(review: WeeklyReview, m: Metric) {
    return review.scoreboard.find(
        (row) => row.label === m.label && unit(row) === unit(m),
    );
}
function rate(review: WeeklyReview) {
    const total = review.results.length;

    if (!total) {
        return null;
    }

    const done = review.results.filter((r) => r === 'Done').length;

    return { done, total, percent: Math.round((100 * done) / total) };
}
function sentence(parts: string[]) {
    return parts.filter(Boolean).join(' ');
}

export function boardBriefing(
    plan: Plan,
    guide: Guide | null,
    followUp: ReturnType<typeof boardFollowUp> = null,
) {
    const { weeklyReviews, execution, dashboard, risks } = plan;
    const last = weeklyReviews.at(-1),
        prior = weeklyReviews.at(-2);
    const outcome = dashboard.find((m) => m.label === execution?.outcome);

    if (!guide || !prior || !last || !outcome || !execution) {
        return null;
    }

    const leads = (execution.leads ?? [execution.lead_metric]).flatMap(
        (label) => dashboard.filter((m) => m.label === label),
    );
    const gap = (m: Metric) => amount(m, Math.abs(m.target - m.current));
    function standing(m: Metric) {
        const detail =
            m.current === m.target
                ? 'target met'
                : m.current > m.target
                  ? gap(m) + ' above target'
                  : gap(m) + ' short';

        return (
            m.label +
            ' · ' +
            amount(m, m.current) +
            ' of ' +
            amount(m, m.target) +
            ' (' +
            detail +
            ').'
        );
    }
    function movement(m: Metric) {
        const before = match(prior!, m),
            after = match(last!, m);

        if (!before || !after) {
            return m.label + ' lacks comparable review data.';
        }

        const start = amount(m, before.current),
            end = amount(m, after.current);
        const change =
            before.current === after.current
                ? 'held at ' + end
                : (after.current > before.current ? 'rose' : 'fell') +
                  ' from ' +
                  start +
                  ' to ' +
                  end;

        return sentence([
            m.label + ' ' + change + '.',
            before.target !== after.target
                ? 'The target changed from ' +
                  amount(m, before.target) +
                  ' to ' +
                  amount(m, after.target) +
                  '.'
                : '',
        ]);
    }
    const then = rate(prior),
        now = rate(last);
    const reliability = now
        ? sentence([
              'We kept ' +
                  now.done +
                  ' of ' +
                  now.total +
                  ' commitments (' +
                  now.percent +
                  '%).',
              then
                  ? 'The previous review recorded ' +
                    then.done +
                    ' of ' +
                    then.total +
                    ' (' +
                    then.percent +
                    '%).'
                  : '',
          ])
        : 'No commitments were scored at the latest review.';
    const missed = last.results.flatMap((result, i) => {
        const promise = prior.commitments[i];

        return promise && result !== 'Done'
            ? [result + ' · ' + promise.owner + ' — ' + promise.action]
            : [];
    });
    const dated = (plan.periodDays ?? 1) > 1 ? 'Period' : 'Day';
    const stale =
        last.cutoff !== dated + ' ' + plan.header.day ||
        dashboard.some((m) => {
            const saved = match(last!, m);

            return (
                !saved ||
                saved.current !== m.current ||
                saved.target !== m.target
            );
        });
    const recorded = prior.date + ' → ' + last.date;
    const short = leads.filter((m) => m.current < m.target);
    const delivered = outcome.current >= outcome.target;
    const riskCount = risks.filter((r) => r.status === 'immediate').length;
    const overdue = risks.filter(
        (r) =>
            r.status !== 'resolved' &&
            r.review_day &&
            r.review_day < plan.header.day,
    );
    const takeaway = sentence([
        standing(outcome),
        ...short.map(standing),
        now && then && now.percent !== then.percent
            ? 'Commitment reliability ' +
              (now.percent < then.percent ? 'fell' : 'rose') +
              ' from ' +
              then.percent +
              '% to ' +
              now.percent +
              '%.'
            : reliability,
    ]);
    const decision =
        delivered && short.length
            ? `Should we sign off now or wait until we close the gap on “${short[0].label}” (${amount(short[0], short[0].current)} of ${amount(short[0], short[0].target)})?`
            : execution.decision ||
              'Which action should we authorize before the next review?';
    const remaining = dashboard.filter(
        (m) => m !== outcome && !leads.includes(m),
    );
    const open = plan.rows.length - plan.currentStats.complete;
    const notes = guide.stops.map((s) => ({ ...s }));
    const update = (index: number, fields: Partial<Guide['stops'][number]>) =>
        Object.assign(notes[index], fields);
    update(0, {
        script: takeaway,
        cue:
            delivered && open
                ? 'Distinguish meeting the outcome target from completing the full plan.'
                : 'State the outcome and the evidence supporting it.',
    });
    update(1, {
        headline:
            outcome.label +
            ' · ' +
            amount(outcome, outcome.current) +
            ' / ' +
            amount(outcome, outcome.target),
        script: sentence([
            movement(outcome),
            ...remaining.map(
                (m) =>
                    m.label +
                    ' · ' +
                    amount(m, m.current) +
                    ' of ' +
                    amount(m, m.target) +
                    '.',
            ),
        ]),
        cue: stale
            ? 'Reconcile live figures with the saved review before reporting a change.'
            : 'Use each dashboard measure separately. Confirm any changes in target or scope.',
    });

    if (leads.length) {
        update(2, {
            script: leads.map((m) => movement(m) + ' ' + standing(m)).join(' '),
            cue: short.length
                ? 'Ask what is needed to close the gap and who can verify completion.'
                : 'Which activity should the team sustain?',
        });
    }

    if (delivered && open) {
        update(3, {
            script:
                notes[3].script +
                ' The outcome target is met, yet ' +
                open +
                (open === 1
                    ? ' task remains open on the sheet.'
                    : ' tasks remain open on the sheet.'),
            cue: 'Confirm whether the timeline needs updating or work remains before sign-off.',
        });
    }

    if (overdue.length) {
        update(4, {
            script:
                notes[4].script +
                '. ' +
                overdue.length +
                ' open risk review ' +
                (overdue.length === 1 ? 'date has' : 'dates have') +
                ' passed.',
            cue: 'Check the register against the latest commitments. Confirm the current status and reset outstanding review dates.',
        });
    }

    update(5, {
        script: reliability,
        cue: missed.length
            ? 'Ask each owner for a recovery date and evidence of completion.'
            : 'Confirm who will report back at the next review.',
        evidence: 'Weekly results · ' + recorded,
    });
    update(6, {
        headline:
            delivered && short.length
                ? 'Decision · ' +
                  short[0].label +
                  ' · ' +
                  gap(short[0]) +
                  ' below target'
                : notes[6].headline,
        script: sentence([
            riskCount
                ? riskCount +
                  (riskCount === 1
                      ? ' risk still needs immediate attention.'
                      : ' risks still need immediate attention.')
                : '',
            decision,
        ]),
        cue:
            'Read back the decision, owner and deadline. Next scheduled review · ' +
            last.next +
            '.',
    });

    return {
        notes,
        recorded,
        followUp,
        stale,
        missed,
        takeaway,
        decision,
        original: execution.decision,
        owners: guide.stops[5].script,
    };
}
