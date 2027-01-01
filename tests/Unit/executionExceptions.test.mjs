import test from 'node:test';
import assert from 'node:assert/strict';
import { executionExceptions } from '../../resources/js/composables/executionExceptions.ts';
import { storeScoreboard } from '../../resources/js/composables/executionScoreboard.ts';

const scores = (day, orders, replies) =>
    storeScoreboard(
        [
            { current: 8, target: 8 },
            { current: replies, target: 45 },
            { current: orders, target: 100 },
        ],
        day,
        40,
        50,
    );
const checks = [{ period: 14, target: 40, metric: 'Paid orders' }];
const history = [
    { cutoff: 'Day 14', scoreboard: [{ label: 'Paid orders', current: 24 }] },
];
const kinds = (day, orders, replies, evidence = history) =>
    executionExceptions(
        scores(day, orders, replies),
        day,
        checks,
        evidence,
    ).map((item) => item.kind);
test('no opening sample and future checkpoint do not imply a missed target', () => {
    assert.deepEqual(kinds(1, 0, 0), ['Missing evidence']);
});
test('a checkpoint due today flags intervention without overdue duplication', () => {
    assert.deepEqual(kinds(14, 24, 30), ['Intervention', 'Intervention']);
});
test('distinguishes late, recovered, met and unverified outcomes', () => {
    assert.deepEqual(kinds(21, 39, 45), ['Overdue checkpoint']);
    assert.deepEqual(kinds(21, 49, 45), ['Recovered']);
    assert.deepEqual(kinds(21, 49, 45, []), ['Missing evidence']);
    assert.deepEqual(
        kinds(21, 49, 45, [
            {
                cutoff: 'Day 14',
                scoreboard: [{ label: 'Paid orders', current: 40 }],
            },
        ]),
        ['Met'],
    );
});
test('period checkpoints do not reuse daily observations', () => {
    assert.equal(
        executionExceptions(scores(21, 49, 45), 21, checks, history, 7)[0].kind,
        'Missing evidence',
    );
});
