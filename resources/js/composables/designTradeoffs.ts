import type { Item, reviewRows } from './proposalReview';
import type { Change, Slot } from './scheduleRefinement';

export function designTradeoffs(
    rows: ReturnType<typeof reviewRows>,
    slots: Slot[],
    changes: Change[],
    capacity: number,
) {
    const task = (id: string) => slots.find((t) => t.id === id);
    const dates = (slot: Slot) =>
        changes.find((c) => c.id === slot.id)?.after ?? slot.before;
    const demo = task('T14'),
        development = task('T7'),
        evidence = task('T8');

    if (
        !demo ||
        !development ||
        !evidence ||
        dates(demo)[0] !== 24 ||
        !Number.isFinite(capacity) ||
        capacity < 0
    ) {
        return null;
    }

    const work = slots.filter(
        (t) =>
            t.group === 'initiatives' &&
            rows.initiatives[t.index].item.raci?.EN === 'R',
    );

    if (
        !work.includes(development) ||
        !work.includes(evidence) ||
        work.some(
            (t) =>
                Object.values(rows.initiatives[t.index].item.raci ?? {}).filter(
                    (v) => v.includes('R'),
                ).length !== 1,
        )
    ) {
        return null;
    }

    const duration = ([a, b]: number[]) => b - a + 1;
    const effort = (t: Slot) => duration(t.before);
    const [start, end] = dates(development);
    const [first, last] = dates(evidence);

    if (!(start < first && first <= end && end < last)) {
        return null;
    }

    const load = (month: number, original: boolean) =>
        work.reduce((sum, t) => {
            const range = original ? t.before : dates(t);

            return (
                sum +
                (month >= range[0] && month <= range[1]
                    ? effort(t) / duration(range)
                    : 0)
            );
        }, 0);
    const horizon = Array.from({ length: 36 }, (_, i) => i + 1);
    const peak = (original: boolean) =>
        Math.max(...horizon.map((m) => load(m, original)));

    if (
        work.some(
            (t) =>
                t !== development &&
                t !== evidence &&
                dates(t)[0] <= last &&
                dates(t)[1] >= start,
        )
    ) {
        return null;
    }

    const overlap = end - first + 1;
    const dev = effort(development),
        docs = effort(evidence);
    const sharedDocs = Math.max(0, docs - capacity * (last - end));
    const sharedDev = Math.min(
        dev,
        Math.max(0, capacity * overlap - sharedDocs),
    );
    const phases = [
        {
            months: [start, first - 1],
            dev: (dev - sharedDev) / (first - start),
            docs: 0,
        },
        {
            months: [first, end],
            dev: sharedDev / overlap,
            docs: sharedDocs / overlap,
        },
        {
            months: [end + 1, last],
            dev: 0,
            docs: (docs - sharedDocs) / (last - end),
        },
    ];
    const leveled = Math.max(
        ...phases.map((p) => p.dev + p.docs),
        ...horizon
            .filter((m) => m < start || m > last)
            .map((m) => load(m, false)),
    );

    return {
        phases,
        leveled,
        original: peak(true),
        even: peak(false),
        prior: demo.before[0],
        effort: dev + docs,
        available: capacity * (last - start + 1),
        start,
        last,
    };
}

type Rows = ReturnType<typeof reviewRows>;
export function optionB(
    rows: Rows,
    slots: Slot[],
    changes: Change[],
    capacity: number,
    reference: { id: string; before: number[]; after: number[] }[],
) {
    const model = designTradeoffs(rows, slots, changes, capacity);

    if (
        !model ||
        capacity !== 2 ||
        model.leveled > 2 ||
        rows.risks.length !== 4 ||
        rows.initiatives.length !== 15 ||
        reference.length !== changes.length ||
        !reference.every((r) =>
            changes.some(
                (c) =>
                    c.id === r.id &&
                    String(c.before) === String(r.before) &&
                    String(c.after) === String(r.after),
            ),
        ) ||
        [
            ...rows.initiatives,
            ...rows.risks,
            ...rows.stakeholders,
            ...rows.key_results,
            ...rows.checkpoints,
        ].some((r) => r.decision === 'Rejected') ||
        rows.initiatives
            .slice(6, 8)
            .some((r) => r.item.tor_references?.length) ||
        rows.risks.some(
            (r, i) =>
                r.item.id !== 'ABCD'[i] ||
                JSON.stringify(r.item) !== JSON.stringify(r.original),
        )
    ) {
        return null;
    }

    const draft: Rows = JSON.parse(JSON.stringify(rows));

    for (const c of changes) {
        const row = draft[c.group][c.index];
        const [start, end] = c.after;

        if (c.group === 'initiatives') {
            Object.assign(row.item, { start, end });
        } else if (c.group === 'risks') {
            row.item.review_day = start;
        } else {
            row.item.period = start;
        }

        row.decision = 'Accepted';
    }

    for (const [index, key] of [
        [6, 'dev'],
        [7, 'docs'],
    ] as const) {
        draft.initiatives[index].item.tor_references = [
            model.phases
                .filter((p) => p[key] > 0)
                .map((p) => 'M' + p.months.join('–') + ' · ' + p[key] + ' FTE')
                .join(' / '),
        ];
    }

    const funding = draft.risks[1];
    funding.item.target_or_threshold =
        'Confirm two engineers, review, rehearsal and venue within budget. No overtime or added spend.';
    funding.decision = 'Accepted';
    draft.risks[2].item.target_or_threshold =
        'Reserve independent review capacity for M17–18. Resolve findings before clearance.';
    draft.risks[3].item.target_or_threshold =
        'Confirm venue and clearance by M22. If late, defer rehearsal and the M24 demo.';

    const additional: Item[] = [
        {
            id: 'E',
            title: 'Two engineers may be unable to share evidence work',
            review_day: 8,
            target_or_threshold:
                'Verify 9 development and 6 documentation engineer-months. Replan if the split fails.',
            objective_impact: { G2: 'direct', G3: 'direct' },
            raci: { EN: 'R', PL: 'A' },
        },
        {
            id: 'F',
            title: 'Rehearsal staffing may be unavailable',
            review_day: 20,
            target_or_threshold:
                'Reserve 2 FTE for M23 within budget. Rehearse only after clearance.',
            objective_impact: { G4: 'direct', G3: 'indirect' },
            raci: { OP: 'R', PL: 'A' },
        },
    ];

    for (const item of additional) {
        draft.risks.push({
            original: JSON.parse(
                JSON.stringify({ ...item, status: 'pending' }),
            ),
            item: { ...item, status: 'pending' },
            decision: 'Accepted',
        });
    }

    return draft;
}
