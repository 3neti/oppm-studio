export type Item = {
    title?: string;
    tor_references?: string[];
    status?: string;
    start?: number;
    end?: number;
    key_results?: string[];
    raci?: Record<string, string>;
    objective_impact?: Record<string, string>;
    id?: string;
    short_label?: string;
    target?: string | number;
    code?: string;
    name?: string;
    label?: string;
    metric?: string;
    period?: number;
    review_day?: number;
    target_or_threshold?: string;
    note?: string;
};
export type Proposal = {
    goal: string;
    completion: string;
    project: string;
    months: number;
    key_results: Item[];
    stakeholders: Item[];
    initiatives: Item[];
    risks: Item[];
    dashboard: Item[];
    execution: { outcome: string; leads: string[]; checkpoints: Item[] };
    review?: string;
    gate?: string;
};
export const sections = {
    key_results: 'Objectives',
    stakeholders: 'Roles',
    initiatives: 'Tasks',
    risks: 'Risks',
    dashboard: 'Measures',
    checkpoints: 'Checkpoints',
    notes: 'Summary & Forecast',
};
export type Section = keyof typeof sections;
export type Decision = 'Pending' | 'Accepted' | 'Rejected';
export type ReviewRow = { item: Item; decision: Decision; original: Item };
export function reviewRows(p: Proposal) {
    const source = {
        ...p,
        checkpoints: p.execution.checkpoints,
        notes: [{ note: p.review }, { note: p.gate }],
    };

    return Object.fromEntries(
        (Object.keys(sections) as Section[]).map((key) => [
            key,
            source[key].map((item) => ({
                item: JSON.parse(JSON.stringify(item)),
                original: item,
                decision: 'Pending',
            })),
        ]),
    ) as Record<Section, ReviewRow[]>;
}

export function reviewedProposal(
    source: Proposal,
    rows: ReturnType<typeof reviewRows>,
) {
    const kept = (key: Section) =>
        rows[key].filter((r) => r.decision === 'Accepted');
    const items = (key: Section) => kept(key).map((r) => r.item);
    const roles = items('stakeholders');
    const goals = items('key_results');
    const codes = roles.map((r) => r.code);
    const ids = goals.map((r) => r.id);
    const prune = (
        links: Record<string, string> | undefined,
        allowed: (string | undefined)[],
    ) =>
        Object.fromEntries(
            Object.entries(links ?? {}).filter(
                ([key, value]) => value && allowed.includes(key),
            ),
        );
    const work = (row: Item) => ({ ...row, raci: prune(row.raci, codes) });
    const labels = new Map(
        kept('dashboard').map((r) => [r.original.label!, r.item.label!]),
    );
    const metrics = items('dashboard');
    const outcome = labels.get(source.execution.outcome);
    const checkpoints = items('checkpoints')
        .filter((c) => labels.has(c.metric!))
        .map((c) => ({ ...c, metric: labels.get(c.metric!)! }));

    return {
        ...source,
        key_results: goals,
        stakeholders: roles,
        initiatives: items('initiatives').map((r) => ({
            ...work(r),
            key_results: r.key_results?.filter((id) => ids.includes(id)) ?? [],
        })),
        risks: items('risks').map((r) => ({
            ...work(r),
            objective_impact: prune(r.objective_impact, ids),
        })),
        dashboard: metrics,
        execution: {
            outcome,
            leads: source.execution.leads
                .filter((label) => labels.has(label))
                .map((label) => labels.get(label)!),
            checkpoints,
        },
        review:
            rows.notes[0].decision === 'Accepted'
                ? rows.notes[0].item.note
                : undefined,
        gate:
            rows.notes[1].decision === 'Accepted'
                ? rows.notes[1].item.note
                : undefined,
    };
}
