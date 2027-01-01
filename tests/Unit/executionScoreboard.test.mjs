import assert from 'node:assert/strict';
import test from 'node:test';
import {
    planScoreboard,
    storeScoreboard,
} from '../../resources/js/composables/executionScoreboard.ts';

const day = (date, launch, replies, orders) =>
    storeScoreboard(
        [
            { current: launch, target: 8 },
            { current: replies, target: 45 },
            { current: orders, target: 100 },
        ],
        date,
        40,
        50,
    );
test('store distinguishes launch completion from outcome and rate gaps', () => {
    const [orders, replies, work] = day(14, 8, 30, 24);
    assert.deepEqual(
        [orders.actual, orders.expected, orders.variance, orders.target],
        ['24', '40', '−16', '100'],
    );
    assert.equal(replies.variance, '−30 pp');
    assert.equal(work.gap, 0);
});
test('an unobserved rate is distinct from zero and projections never become expectations', () => {
    assert.equal(day(1, 0, 0, 0)[1].actual, '—');
    assert.equal(day(14, 8, 0, 0)[1].actual, '0%');
    assert.equal(day(21, 8, 45, 49)[0].gap, null);
    assert.equal(day(21, 8, 45, 49)[1].variance, '0 pp');
});
const plan = {
    day: 21,
    days: 21,
    dashboard: [
        { label: 'Cash', current: 125000, target: 200000, currency: true },
        { label: 'Kits', current: 9, target: 10 },
        { label: 'Packages', current: 3, target: 3 },
    ],
    leads: ['Kits'],
    outcome: 'Packages',
    checks: [{ metric: 'Kits', period: 10, target: 1 }],
    ends: [7, 10, 15, 21],
    complete: 2,
};
test('outcome and leads come first, deadlines use final targets and gaps stay signed', () => {
    const rows = planScoreboard(plan);
    assert.deepEqual(
        rows.map((r) => r.variance),
        ['0', '−1', '−$75,000', '−2'],
    );
    assert.deepEqual(
        rows.map((r) => r.role),
        ['Outcome', 'Lead', 'Measure', 'Work'],
    );
});
test('uses only a matching dated checkpoint, with tasks due to date and live edits', () => {
    const rows = planScoreboard({ ...plan, day: 10 });
    assert.deepEqual(
        rows.map((r) => r.variance),
        ['—', '+8', '—', '0'],
    );
    assert.equal(planScoreboard({ ...plan, day: 11 })[1].expected, '—');
    assert.equal(planScoreboard({ ...plan, complete: 4 })[3].gap, 0);
});
test('same-day and missed replies reverse variance while preserving assessment', () => {
    const lead = day(14, 8, 30, 24)[1];
    assert.equal(lead.inverse.actual, '40%');
    assert.equal(lead.inverse.variance, '+30 pp');
    assert.equal(lead.inverse.verdict, 'Behind');
    assert.equal(lead.verdict, lead.inverse.verdict);
    assert.equal(day(1, 0, 0, 0)[1].inverse.actual, '—');
    assert.equal(day(21, 8, 46, 49)[1].inverse.verdict, 'Ahead');
    assert.equal(day(21, 8, 45, 49)[1].inverse.verdict, 'On target');
});
test('remaining counts and funding respect dated expectations and zero floor', () => {
    const rows = planScoreboard(plan);
    assert.equal(rows[1].inverse.actual, '1');
    assert.equal(rows[1].inverse.direction, 'lower');
    assert.equal(rows[2].inverse.actual, '$75,000');
    assert.equal(planScoreboard({ ...plan, day: 11 })[1].inverse.gap, null);
    assert.equal(day(21, 8, 45, 101)[0].inverse.actual, '0');
});
