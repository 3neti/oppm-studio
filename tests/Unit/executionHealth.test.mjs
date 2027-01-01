import assert from 'node:assert/strict';
import test from 'node:test';
import { executionGuide } from '../../resources/js/composables/executionGuide.ts';

function health(day, current, options = {}) {
    return executionGuide({
        header: { day, objective: 'Deliver', project: 'Example' },
        days: 21,
        rows: [],
        risks: [],
        summary: [],
        roles: [],
        currentStats: { complete: 0 },
        execution: {
            outcome: 'Orders',
            leads: ['Calls'],
            checkpoint: { metric: 'Calls', period: 10, target: 1 },
        },
        dashboard: [
            { label: 'Orders', current: 0, target: 3 },
            { label: 'Calls', current, target: 10 },
        ],
        comparison: {
            Dashboard: [{ label: 'Calls', current, delta: current }],
        },
        ...options,
    }).health;
}
test('separates future, due and overdue targets from immediate risks', () => {
    assert.equal(health(3, 0).label, 'Monitoring');
    const review = health(3, 0, {
        risks: [{ id: 'A', title: 'Delay', status: 'immediate', raci: {} }],
    });
    assert.equal(review.label, 'Needs attention');
    assert.match(review.rows[2].lines[0], /7 days left/);
    assert.equal(health(10, 0).label, 'Due today');
    assert.equal(health(10, 0, { periodDays: 7 }).label, 'Due this period');
    assert.equal(health(11, 0).label, 'Overdue');
    assert.equal(health(11, 1).label, 'Monitoring');
    assert.equal(health(21, 1).label, 'Due today');
});
test('compares lead metrics to baseline and handles unavailable or removed evidence', () => {
    assert.match(health(3, 1).rows[1].lines[0], /\+1 since baseline/);
    assert.match(
        health(3, 1, { comparison: {} }).rows[1].lines[0],
        /No baseline/,
    );
    assert.equal(health(3, 1, { execution: null }).label, 'Check setup');
    assert.equal(
        health(3, 1, {
            comparison: {
                Dashboard: [{ label: 'Calls', current: 1, delta: -1 }],
            },
        }).label,
        'Needs attention',
    );
    assert.equal(
        health(11, 1, {
            dashboard: [
                { label: 'Orders', current: 3, target: 3 },
                { label: 'Calls', current: 1, target: 10 },
            ],
        }).label,
        'Goal reached',
    );
});
