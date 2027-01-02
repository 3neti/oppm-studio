import type { boardBriefing } from './boardBriefing';
import type { executionGuide } from './executionGuide';
import type { RecoveryMark } from './recoverySheet';
import type { resourceStatus, ResourceHistory } from './resourcePlan';
type Guide = ReturnType<typeof executionGuide>;
type Status = NonNullable<ReturnType<typeof resourceStatus>>;
const fmt = (v: number) => Number(v.toFixed(2));
export function resourceLine(state: ResourceHistory, status: Status) {
    const { current, latest } = status;

    const tasks =
        state.plan.tasks.length <= 4
            ? state.plan.tasks.map((t) => 'T' + (t.index + 1)).join('/')
            : state.plan.tasks.length + ' selected tasks';

    return `P${latest.period} resources · ${tasks}  |  ${fmt(current.actual)} of ${fmt(current.budget)} ${state.plan.unit} used  |  ${fmt(current.remaining)} left  |  ${status.status}  |  Forecast P${current.forecast} / target P${state.plan.deadline}`;
}
export function resourceMarks(
    state: ResourceHistory,
    status: Status,
    count: number,
): RecoveryMark[] {
    if (count >= 4) {
        return [];
    }

    const text = resourceLine(state, status).replace(
        state.plan.unit,
        /^[\x20-\x7e]+$/.test(state.plan.unit)
            ? state.plan.unit
            : 'effort units',
    );

    return [
        {
            x: 94,
            y: 559.4,
            w: 620,
            h: 8.4,
            fill: status.current.feasible ? '#dcf5ee' : '#fff0d8',
        },
        {
            x: 96,
            y: 566,
            w: 616,
            h: 0,
            text,
            size: Math.min(7.5, 1000 / text.length),
            fill: status.current.feasible ? '#075e52' : '#893608',
        },
    ];
}
export function resourceBriefing(
    guide: Guide,
    state: ResourceHistory,
    status: Status,
    weekly: ReturnType<typeof boardBriefing>,
) {
    const { plan, approval } = state;
    const { latest, current, base, baseline, trial } = status;

    if (!approval || !baseline || !trial || !base) {
        return null;
    }

    const cutoff = 'Resource report · P' + latest.period;
    const owners = plan.tasks
        .map((t) => 'T' + (t.index + 1) + ' · ' + t.owner)
        .join(' / ');
    const takeaway = resourceLine(state, status);
    const allocation = plan.tasks
        .map(
            (t, i) =>
                'T' +
                (t.index + 1) +
                ' · ' +
                fmt(Number(base.work[i].remaining) - approval.savings[i]),
        )
        .join(' / ');
    const escalation = state.escalation;
    const decision = escalation
        ? 'P' +
          escalation.period +
          ' escalation · ' +
          escalation.accountable +
          ' to review ' +
          escalation.responsible +
          '’s action by P' +
          escalation.due
        : current.feasible
          ? 'Retain P' + plan.deadline + ' subject to outcome and cost checks?'
          : 'Revisit scope or adjust the P' + plan.deadline + ' deadline?';
    const stops = guide.stops.map((s) => ({ ...s }));
    const tasks = plan.tasks.map((t) => ({
        kind: 'task' as const,
        index: t.index,
    }));
    const movement = 'P' + baseline.forecast + ' → P' + current.forecast;
    const audience = [
        status.status,
        movement,
        status.capacity + ' ' + plan.unit + ' per period',
        fmt(current.remaining) + ' ' + plan.unit + ' left',
        approval.funding
            ? `+${approval.funding.currency} ${approval.funding.cost} · R ${approval.funding.responsible} / A ${approval.funding.accountable}`
            : 'Confirm scope and costs separately.',
        owners,
        'Target P' + plan.deadline,
    ];
    const update = (
        i: number,
        headline: string,
        script: string,
        cue: string,
    ) => {
        Object.assign(stops[i], {
            headline,
            script,
            cue,
            evidence: cutoff,
            regions: tasks,
        });
    };
    update(
        1,
        status.status,
        takeaway,
        'Confirm the forecast with the accountable owners.',
    );
    update(
        2,
        'Approved recovery',
        allocation + ' ' + plan.unit + ' remaining at approval.',
        'Review the allocation against each task window.',
    );
    update(
        3,
        fmt(current.actual) + ' ' + plan.unit + ' used',
        status.pending
            ? 'Awaiting follow-up.'
            : (current.remaining ? 'Estimated' : 'Reported') +
                  ' savings of ' +
                  fmt(status.saved) +
                  ' against ' +
                  fmt(baseline.remaining - trial.remaining) +
                  ' ' +
                  plan.unit +
                  '.',
        approval.basis,
    );
    update(
        5,
        'Recovery owners',
        owners,
        'Confirm the evidence for each saving.',
    );
    Object.assign(stops[6], {
        headline: decision,
        script: decision + ' ' + (escalation?.action ?? stops[6].script),
    });
    const lessons = [0, 2, 1, 5].map((i) => {
        const s = stops[i];

        return {
            score: s.headline,
            detail: s.script,
            evidence: s.evidence,
            question: s.cue,
            regions: s.regions,
        };
    });

    return {
        guide: { ...guide, cutoff, stops, lessons },
        notes: {
            notes: stops,
            recorded: 'P' + base.period + ' to P' + latest.period,
            followUp: weekly?.followUp ?? null,
            stale: weekly?.stale ?? false,
            missed: weekly?.missed ?? [],
            takeaway,
            owners,
            decision,
            original: weekly?.original ?? '',
        },
        audience,
    };
}
