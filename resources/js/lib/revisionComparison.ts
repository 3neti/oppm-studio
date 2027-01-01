import type { ArchivedPdf } from './revisionArchive';

type Metric = {
    label: string;
    current: number;
    target: number;
    currency: boolean;
    currency_code?: string;
};
type Action = {
    id: string;
    decision: string;
    outcome: string;
    action: string;
    owner: string;
    due: string;
    status: string;
};
export type RevisionFacts = {
    date: string | null;
    tasks: { title: string; status: string }[];
    metrics: Metric[];
    risks: { title: string; status: string | null; owner: string | null }[];
    actions: Action[];
};

type Change = {
    label: string;
    before: string;
    after: string;
    date?: string | null;
};
type Source = Pick<ArchivedPdf, 'facts' | 'classification' | 'revision'>;
function amount(row: Metric, n: number) {
    const prefix = !row.currency
        ? ''
        : !row.currency_code || row.currency_code === 'USD'
          ? '$'
          : row.currency_code + ' ';

    return prefix + n.toLocaleString('en-US');
}
function actionText(row: Action) {
    return [
        row.outcome,
        row.decision,
        row.owner,
        row.action,
        row.status + ' · due ' + row.due,
    ].join(' · ');
}
function records(snapshot: RevisionFacts) {
    const records = new Map<string, { label: string; value: string }>();
    function add(label: string, value: string, key = label) {
        let index = 0;

        while (records.has(key + ':' + index)) {
            index++;
        }

        records.set(key + ':' + index, { label, value });
    }

    for (const task of snapshot.tasks) {
        add('Task · ' + task.title, task.status.replaceAll('_', ' '));
    }

    for (const risk of snapshot.risks) {
        add(
            'Risk · ' + risk.title,
            [risk.status || 'Unrated', risk.owner].filter(Boolean).join(' · '),
        );
    }

    for (const metric of snapshot.metrics) {
        add(
            'Measure · ' + metric.label,
            amount(metric, metric.current) +
                ' of ' +
                amount(metric, metric.target),
        );
    }

    for (const action of snapshot.actions) {
        add('Board action', actionText(action), 'action:' + action.id);
    }

    return records;
}
function ruling(item: Action) {
    const verb = item.decision.split(' ')[0].toLowerCase();
    const outcome = item.outcome.toLowerCase();

    if (
        (verb === 'approve' && outcome === 'approved') ||
        (verb === 'defer' && outcome === 'deferred') ||
        (verb === 'reject' && outcome === 'rejected')
    ) {
        return (
            'The board ' +
            outcome +
            item.decision.slice(verb.length).replace(/[.]+$/, '') +
            '. '
        );
    }

    return item.outcome + ' — ' + item.decision.replace(/[.]+$/, '') + '. ';
}
function changesFor(a: RevisionFacts, b: RevisionFacts) {
    const changes: Change[] = [];
    const sentences: string[] = [];
    const complete = (s: RevisionFacts) =>
        s.tasks.filter((t) => t.status === 'complete').length;
    const completed = (s: RevisionFacts) =>
        complete(s) + ' of ' + s.tasks.length;

    if (completed(a) !== completed(b)) {
        const delta = complete(b) - complete(a);
        sentences.push(
            delta > 0 && a.tasks.length === b.tasks.length
                ? 'The team completed ' +
                      delta +
                      ' more ' +
                      (delta === 1 ? 'task' : 'tasks') +
                      ', bringing the total to ' +
                      completed(b) +
                      '.'
                : 'Task completion changed from ' +
                      completed(a) +
                      ' to ' +
                      completed(b) +
                      '.',
        );
    }

    const prior = records(a),
        current = records(b);

    for (const key of new Set([...prior.keys(), ...current.keys()])) {
        const old = prior.get(key),
            now = current.get(key);

        if (old?.value === now?.value) {
            continue;
        }

        const label = (now ?? old)!.label;
        changes.push({
            date: b.date,
            label,
            before: old?.value ?? 'Not listed',
            after: now?.value ?? 'Not listed',
        });

        if (!old || !now) {
            continue;
        }

        if (label.startsWith('Measure · ')) {
            const metric = b.metrics.find(
                (m) => 'Measure · ' + m.label === label,
            );
            const before = a.metrics.find((m) => m.label === metric?.label);

            if (
                b.metrics.filter((m) => m.label === metric?.label).length ===
                    1 &&
                a.metrics.filter((m) => m.label === metric?.label).length ===
                    1 &&
                metric &&
                before &&
                metric.target === before.target &&
                metric.currency === before.currency &&
                metric.currency_code === before.currency_code
            ) {
                const delta = metric.current - before.current;
                sentences.push(
                    metric.label +
                        ' ' +
                        (delta > 0 ? 'rose' : 'fell') +
                        ' by ' +
                        amount(metric, Math.abs(delta)) +
                        ' to ' +
                        now.value +
                        '.',
                );
            } else {
                sentences.push(
                    label.slice(10) +
                        ' changed from ' +
                        old.value +
                        ' to ' +
                        now.value +
                        '.',
                );
            }
        }

        if (label.startsWith('Risk · ')) {
            sentences.push(
                label.slice(7) +
                    ' changed from ' +
                    old.value +
                    ' to ' +
                    now.value +
                    '.',
            );
        }
    }

    for (const item of b.actions) {
        const prev = a.actions.find((x) => x.id === item.id);

        if (!prev || actionText(prev) !== actionText(item)) {
            const decision =
                !prev ||
                prev.outcome !== item.outcome ||
                prev.decision !== item.decision
                    ? ruling(item)
                    : '';
            sentences.push(
                decision +
                    item.owner +
                    ' · ' +
                    item.action.replace(/[.]+$/, '') +
                    '. Due ' +
                    item.due +
                    ' (' +
                    item.status.toLowerCase() +
                    ').',
            );
        }
    }

    if (!sentences.length && changes.length) {
        sentences.push(
            changes.length +
                (changes.length === 1
                    ? ' tracked field changed.'
                    : ' tracked fields changed.'),
        );
    }

    if (changes.length) {
        const urgent = b.risks
            .filter((r) => r.status === 'immediate')
            .map((r) => r.title);

        if (urgent.length) {
            sentences.push('Immediate attention — ' + urgent.join(', ') + '.');
        }
    }

    return { changes, sentences };
}
export function compareRevisions(first: Source, second: Source) {
    const [a, b] =
        first.revision < second.revision ? [first, second] : [second, first];
    const changes: Change[] = [];
    const sentences: string[] = [];

    if (a.classification !== b.classification) {
        changes.push({
            label: 'Classification',
            before: a.classification,
            after: b.classification,
        });
    }

    if (!a.facts || !b.facts) {
        sentences.push(
            'An older archive lacks structured project data. Compare the original PDFs for operational changes.',
        );
    } else {
        for (const date of new Set(
            [...b.facts, ...a.facts].map((s) => s.date),
        )) {
            const before = a.facts.find((s) => s.date === date),
                after = b.facts.find((s) => s.date === date);

            if (!before || !after) {
                changes.push({
                    date,
                    label: 'Meeting',
                    before: before ? 'Included' : 'Absent',
                    after: after ? 'Included' : 'Absent',
                });
                sentences.push(
                    'Meeting ' + date + (before ? ' removed.' : ' added.'),
                );
                continue;
            }

            const result = changesFor(before, after);
            changes.push(...result.changes);

            if (result.sentences.length) {
                sentences.push(
                    (date ? date + ' · ' : '') + result.sentences.join(' '),
                );
            }
        }
    }

    if (a.classification !== b.classification) {
        sentences.push(
            'Classification changed from ' +
                a.classification +
                ' to ' +
                b.classification +
                '.',
        );
    }

    return {
        from: a.revision,
        to: b.revision,
        changes,
        narrative:
            sentences.join(' ') || 'No changes detected in the tracked fields.',
    };
}
