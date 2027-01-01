import assert from 'node:assert/strict';
import test from 'node:test';
import {
    pace,
    projectPaces,
    storePace,
} from '../../resources/js/composables/executionPace.ts';

test('store separates launch average from recent sales and keeps full precision', () => {
    const store = (day, current) =>
        pace(storePace(day, { current, target: 100 }, 30, 24));
    assert.equal(store(1, 0).projected, null);
    assert.equal(store(14, 24).needed, 4.75);
    assert.equal(Math.round(store(14, 24).projected), 51);
    const last = store(21, 49);
    assert.equal(last.needed, 51 / 9);
    assert.equal(last.projected, 49 + (25 / 7) * 9);
    assert.equal(Math.round(last.change), 59);
    assert.equal(last.duration + 21, 36);
});
const kits = { label: 'Kits', current: 9, target: 10 };
const plan = {
    dashboard: [kits, { label: 'Funds', currency: true }],
    day: 21,
    days: 21,
    periodDays: 1,
    outcome: 'Kits',
    leads: ['Funds'],
    complete: 10,
    ends: Array(22).fill(21),
};
const reviews = [
    {
        date: '2026-12-21',
        cutoff: 'Day 21',
        scoreboard: [{ ...kits, current: 8 }],
    },
    {
        date: '2026-12-28',
        next: '2027-01-04',
        cutoff: 'Day 21',
        scoreboard: [kits],
    },
];
test('calendar recovery leaves the closed plan intact and excludes currency', () => {
    const rows = projectPaces(plan, reviews);
    assert.equal(rows.length, 2);
    const [kit, tasks] = rows;
    assert.equal(kit.observed, 1 / 7);
    assert.equal(kit.window, 7);
    assert.equal(pace(kit, 5).needed, 0.2);
    assert.equal(pace(kit).needed, null);
    assert.equal(pace(kit).projected, 9);
    assert.equal(pace(kit, 7).duration, 7);
    assert.equal(pace(tasks, 7).needed, 12 / 7);
    assert.equal(pace(tasks, 7).projected, null);
});
test('unmatched reviews and zero gains never imply a completion date', () => {
    for (const metric of [
        { ...kits, target: 11 },
        { ...kits, current: 10 },
        kits,
    ]) {
        const [row] = projectPaces(plan, [
            { ...reviews[0], scoreboard: [metric] },
            reviews[1],
        ]);
        assert.equal(pace(row, 7).duration, null);
    }
});
