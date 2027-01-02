import assert from 'node:assert/strict';
import test from 'node:test';
import { linkedBriefing } from '../../resources/js/composables/linkedBriefing.ts';
const report = {
    parentStatus: 'on_hold',
    total: 22,
    counts: { complete: 3, in_progress: 9 },
    metrics: [
        { label: 'Qualified kits', current: 8, target: 10 },
        {
            label: 'Total received',
            current: 50000,
            target: 200000,
            currency: true,
        },
    ],
    risks: [{ status: 'immediate', title: 'Private risk' }],
    flags: [{ kind: 'Mismatch' }, { kind: 'Escalate' }],
    recoveries: [],
};
const history = [
    { plan: 'Private plan', finish: '2027-01-04' },
    { evidence: 'Private evidence', reference: 'Private ref' },
    { review: 'Private note', actor: 'Mike' },
];
test('briefs the current child even without review history', () => {
    const b = linkedBriefing(report, 'Task 7');
    assert.match(b.audience[0], /on hold.*3 of 22/);
    assert.match(b.score, /8 of 10.*\$50,000 of \$200,000/);
    assert.equal(b.audience.length, 7);
});
test('only verified current closures count and private history stays off the audience screen', () => {
    const t = { id: 'a', status: 'Closed', history, closedOn: '2027-01-04' };
    const b = linkedBriefing(
        {
            ...report,
            recoveries: [
                t,
                { ...t, status: 'Requested', closedOn: '2027-01-01' },
                { ...t, status: 'Evidence returned', closedOn: null },
                { ...t, status: 'Evidence submitted', closedOn: null },
            ],
        },
        'Task 7',
    );
    assert.match(
        b.recovery,
        /2 open actions.*1 awaiting evidence review.*1 returned.*1 verified closure/,
    );
    assert.equal(b.actions.at(-1).reference, 'Private ref');
    assert.doesNotMatch(b.audience.join(' '), /Private|Mike/);
    assert.match(b.next, /submitted evidence/);
    assert.equal(b.flags.length, 2);
});

test('keeps conflicting parent counts separate and removes the warning on agreement', () => {
    const parent = {
        dashboard: [
            { label: 'Completed', target: 11, current: 2, currency: false },
        ],
        currentStats: { tasks: 11, complete: 3 },
    };
    const snapshot = {
        ...report,
        recoveries: [
            { status: 'Accepted', history: [{ plan: 'Private instructions' }] },
        ],
    };
    const b = linkedBriefing(snapshot, 'Task 7', parent);
    assert.match(b.warning, /dashboard shows 2.*grid shows 3/);
    assert.match(
        b.recovery,
        /1 open action · 1 accepted plan · 0 verified closures/,
    );
    parent.dashboard[0].current = 3;
    assert.equal(linkedBriefing(snapshot, 'Task 7', parent).warning, '');
});
