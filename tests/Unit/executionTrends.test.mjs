import assert from 'node:assert/strict';
import test from 'node:test';
import {
    executionTrends,
    presentationHistory,
    trendHeadline,
} from '../../resources/js/composables/executionTrends.ts';
const mapping = { outcome: 'Orders', leads: ['Calls', 'Visits'] };
const dashboard = [
    { label: 'Orders', current: 99, target: 100 },
    { label: 'Calls', current: 4, target: 10 },
    { label: 'Visits', current: 3, target: 4 },
];
const history = [
    {
        scoreboard: [{ ...dashboard[0], current: 1, target: 4 }, dashboard[1]],
        results: [],
    },
    {
        scoreboard: [
            dashboard[2],
            { ...dashboard[0], current: 2, target: 10 },
            { ...dashboard[1], currency: true },
        ],
        results: ['Done', 'Missed', 'Carry forward', 'Done'],
    },
];
test('uses snapshot targets and comparable units without substituting live values', () => {
    const charts = executionTrends(history, dashboard, mapping);
    assert.deepEqual(
        charts.map((c) => c.points.map((p) => p?.value ?? null)),
        [
            [25, 20],
            [4, null],
            [null, 3],
            [null, 50],
        ],
    );
});
test('keeps zero distinct from missing and supports older lead assignments', () => {
    const charts = executionTrends(
        [
            {
                scoreboard: [{ ...dashboard[1], current: 0 }],
                results: ['Missed'],
            },
        ],
        dashboard,
        { lead_metric: 'Calls' },
    );
    assert.deepEqual(
        charts.map((c) => c.points[0]?.value ?? null),
        [null, 0, 0],
    );
    assert.deepEqual(
        executionTrends([], dashboard, null).map((c) => c.points),
        [[], [], []],
    );
});

test('shows comparable review history without sending owner notes to the board', () => {
    const reviews = history.map((r, i) => ({
        ...r,
        date: '2026-12-' + (10 + i * 7),
        commitments: [{ action: 'PRIVATE' }],
        results: i ? r.results : ['Done'],
    }));
    assert.equal(
        presentationHistory(reviews.slice(0, 1), dashboard, mapping),
        null,
    );
    const board = presentationHistory(reviews, dashboard, mapping);
    assert(!JSON.stringify(board).includes('PRIVATE'));
    assert.equal(
        trendHeadline(board, 1),
        'Orders · 2 / 10 · 20% at 2026-12-17',
    );
    assert.equal(
        trendHeadline(board, 5),
        'Commitment reliability · 100% → 50%',
    );
    assert.equal(trendHeadline(board, 4), null);
    assert.equal(board.charts[1].coords[1], null);
    assert.equal(board.charts[2].coords[0], null);
});
