import assert from 'node:assert/strict';
import test from 'node:test';
import { compareRevisions } from '../../resources/js/lib/revisionComparison.ts';

const initial = {
    revision: 1,
    classification: 'Internal',
    facts: [
        {
            date: '2026-12-21',
            tasks: [],
            risks: [],
            metrics: [],
            actions: [],
        },
        {
            date: '2026-12-28',
            tasks: [{ title: 'Install', status: 'in_progress' }],
            risks: [{ title: 'Delivery', status: 'pending', owner: 'Ops' }],
            metrics: [
                {
                    label: 'Funding',
                    current: 100000,
                    target: 200000,
                    currency: true,
                },
                { label: 'Kits', current: 8, target: 10, currency: false },
            ],
            actions: [
                {
                    id: 'a',
                    outcome: 'Deferred',
                    decision: 'Wait',
                    owner: 'Ops',
                    action: 'Review.',
                    due: '2027-01-04',
                    status: 'Outstanding',
                },
            ],
        },
    ],
};
test('compares matching book meetings in revision order, including accountability', () => {
    const updated = structuredClone(initial);
    updated.revision = 2;
    const sheet = updated.facts[1];
    sheet.tasks[0].status = 'complete';
    sheet.risks[0].status = 'resolved';
    sheet.metrics[0].current += 25000;
    sheet.metrics[1].current++;
    sheet.actions[0].owner = 'QA';
    const { changes, narrative } = compareRevisions(updated, initial);
    assert.equal(changes.length, 5);
    assert.ok(changes.every((c) => c.date === '2026-12-28'));
    assert.match(narrative, /\$25,000/);
    assert.match(narrative, /9 of 10/);
    assert.match(narrative, /QA/);
    assert.match(narrative, /Delivery/);
    assert.doesNotMatch(narrative, /2026-12-21/);
});
test('legacy copies only report known changes', () => {
    const report = compareRevisions(initial, {
        revision: 2,
        classification: 'Confidential',
    });
    assert.equal(report.changes.length, 1);
    assert.match(report.narrative, /older archive/);
    assert.doesNotMatch(report.narrative, /Funding/);
});
test('distinguishes currency changes, removed meetings and unchanged data', () => {
    const later = structuredClone(initial);
    later.revision++;
    assert.equal(compareRevisions(initial, later).changes.length, 0);
    later.facts.shift();
    later.facts[0].metrics[0].currency_code = 'PHP';
    const result = compareRevisions(initial, later);
    assert.equal(result.changes.length, 2);
    assert.match(result.narrative, /PHP/);
    assert.doesNotMatch(result.narrative, /rose|fell/);
});
test('summarizes a ruling once and keeps unresolved immediate risks visible', () => {
    const later = structuredClone(initial);
    later.revision = 2;
    later.facts[1].risks[0].status = 'immediate';
    Object.assign(later.facts[1].actions[0], {
        outcome: 'Approved',
        decision: 'Approve the rehearsal.',
    });
    const { narrative } = compareRevisions(initial, later);
    assert.match(narrative, /The board approved the rehearsal\./);
    assert.match(narrative, /Immediate attention — Delivery/);
});
