import type { boardBriefing } from './boardBriefing';
import type { trackRecovery } from './engineeringForecast';
import type { executionGuide } from './executionGuide';
import type { GridData } from './useGridInspection';

type Guide = ReturnType<typeof executionGuide>;
type Stop = Guide['stops'][number];
const fmt = (n: number) => Number(n.toFixed(2));

export function recoveryBriefing(
    guide: Guide,
    tracking: NonNullable<ReturnType<typeof trackRecovery>>,
    risks: GridData['risks'],
    weekly: ReturnType<typeof boardBriefing>,
) {
    const {
        baseline,
        latest,
        approval,
        updated,
        complete,
        savings,
        target,
        status,
        phases,
    } = tracking;
    const cutoff = 'Engineering · M' + latest.month;
    const period = 'M' + baseline.month + ' to M' + latest.month;
    const movement = updated
        ? `M${baseline.demo} → M${latest.demo}`
        : `M${baseline.demo} forecast`;
    const effort = `${fmt(latest.actual)} of 15 engineer-months used · ${fmt(latest.remaining)} remaining`;
    const outcome = updated
        ? `${complete ? 'Reported' : 'Estimated'} savings of ${fmt(savings)} against ${fmt(target)} planned engineer-months.`
        : 'The team has not yet reported against the approved allocation.';
    const owners = `Development · ${approval.owners[0]}. Evidence · ${approval.owners[1]}.`;
    const decision =
        latest.demo > 24
            ? 'Keep M24 conditional or move the investor demonstration to M' +
              latest.demo +
              '?'
            : latest.actual + latest.remaining > 15
              ? 'How will we cover the excess effort within budget?'
              : 'Retain M24 subject to independent review and clearance?';
    const takeaway = `The investor demonstration was forecast for M${baseline.demo} at M${baseline.month}. ${status}. ${effort}.`;
    const open = risks.flatMap((r, index) =>
        r.status !== 'resolved' ? [{ r, index }] : [],
    );
    const tasks: Stop['regions'] = [
        { kind: 'task', index: 6 },
        { kind: 'task', index: 7 },
    ];
    const demo: Stop['regions'] = [{ kind: 'task', index: 13 }];
    const schedule = phases
        .map(
            (p) =>
                `M${p.month} · ${fmt(p.dev)} development + ${fmt(p.docs)} evidence`,
        )
        .join('. ');
    const actuals = phases
        .filter((p) => p.actual)
        .map(
            (p) =>
                `M${p.month} · ${fmt(p.actual![0])} development + ${fmt(p.actual![1])} evidence`,
        )
        .join('. ');
    const stops = guide.stops.map((s) => ({ ...s }));
    function set(
        i: number,
        headline: string,
        script: string,
        cue: string,
        evidence: string,
        regions: Stop['regions'],
    ) {
        Object.assign(stops[i], { headline, script, cue, evidence, regions });
    }
    set(
        0,
        'Investor demonstration by M24',
        takeaway,
        'Start with the investor outcome. Engineering completion alone does not authorize the demonstration.',
        'Project objective · Task 14',
        [{ kind: 'header', index: 0 }, ...demo],
    );
    set(
        1,
        movement +
            ' · ' +
            (complete ? 'Engineering reported complete' : status),
        effort + '. ' + outcome,
        complete
            ? 'Confirm that the evidence is ready for independent review in M17.'
            : 'Compare the saved forecast with the latest estimate. Confirm whether the work left can fit before M17.',
        'Engineering effort · Demo outlook',
        [...tasks, ...demo],
    );
    set(
        2,
        'Two engineers · no additional budget',
        'Approved allocation in engineer-months. ' + schedule + '.',
        complete
            ? 'Confirm that the team met the allocation without overtime or new spending.'
            : 'Ask whether the team can maintain the split without overtime.',
        'Approved allocation · Tasks 7 and 8',
        tasks,
    );
    set(
        3,
        complete
            ? 'Engineering reported complete'
            : fmt(latest.remaining) + ' engineer-months still open',
        (actuals
            ? 'Reported effort. ' + actuals + '. '
            : 'No consecutive reports for monthly actuals. ') + outcome,
        'Check the evidence behind the estimate. ' + approval.basis,
        'Approved / actual · Development and evidence',
        tasks,
    );
    set(
        4,
        open.length + ' open risks · protect the clearance gate',
        'Retain independent review, venue clearance and the go/no-go decision. Defer the event if clearance is missing.',
        'Confirm the reviewer’s findings and ask for the clearance record before committing.',
        'Risk register · Review and clearance',
        open.length
            ? open.map(({ index }) => ({ kind: 'risk', index }))
            : [{ kind: 'task', index: 11 }],
    );
    set(
        5,
        'Who owns the recovery?',
        owners + ' ' + outcome,
        'Ask each owner to confirm delivered work and the next evidence check.',
        'Accountable roles · Recovery report',
        tasks,
    );
    set(
        6,
        decision,
        'Record the decision, accountable owner and next review. The latest engineering forecast is M' +
            latest.demo +
            '.',
        'Read back the decision and outstanding conditions. Do not imply approval of the demonstration.',
        'Task 14 · Summary & Forecast',
        [...demo, ...guide.stops[6].regions],
    );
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
    const notes = {
        ...weekly,
        notes: stops,
        recorded: updated ? period : 'M' + baseline.month,
        followUp: weekly?.followUp ?? null,
        stale: weekly?.stale ?? false,
        missed: weekly?.missed ?? [],
        takeaway,
        decision,
        original: weekly?.original ?? '',
        owners,
    };

    return {
        guide: { ...guide, cutoff, stops, lessons },
        notes,
        audience: [
            movement + ' · ' + status,
            effort,
            'Approved savings · ' + fmt(target) + ' engineer-months',
            outcome,
            'Keep the independent review and go/no-go decision.',
            owners,
            'Forecast M' + latest.demo + ' · Target M24',
        ],
    };
}
