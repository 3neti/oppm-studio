import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { load } from 'js-yaml';
import {
    engineeringPlan,
    forecastEngineering,
} from '../../resources/js/composables/engineeringForecast.ts';
import { optionB } from '../../resources/js/composables/designTradeoffs.ts';
import { reviewRows } from '../../resources/js/composables/proposalReview.ts';
import {
    scheduleSlots,
    parseChanges,
} from '../../resources/js/composables/scheduleRefinement.ts';
const read = (file) =>
    readFileSync(new URL('../../' + file, import.meta.url), 'utf8');
const rows = reviewRows(
    load(read('public/agents/examples/v1/briefs/flying-bicycle-proposal.yaml'))
        .proposal,
);
const slots = scheduleSlots(rows);
const source = read('resources/oppm/flying-bicycle-month-24.json');
const draft = optionB(
    rows,
    slots,
    parseChanges(source, slots, 36),
    2,
    JSON.parse(source),
);
const tasks = draft.initiatives.map(({ item }) => ({
    ...item,
    start_month: item.start,
    end_month: item.end,
}));
const plan = engineeringPlan(tasks);
const assess = (a, b, c, d, month = 14) =>
    forecastEngineering(plan, month, [
        { actual: a, remaining: b },
        { actual: c, remaining: d },
    ]);
test('reads approved allocations, hides stale schedules and leaves missing reports unknown', () => {
    assert.deepEqual(assess('', 0, 0, 0).planned, [9, 2]);
    assert.equal(assess('', 0, 0, 0).result, undefined);
    assert.equal(assess(-1, 0, 0, 0).result, undefined);
    const edited = structuredClone(tasks);
    edited[13].start_month = 25;
    assert.equal(engineeringPlan(edited), null);
});
test('forecasts from remaining work independently of recorded spend', () => {
    const good = assess(9, 0, 2, 4).result;
    assert.equal(good.demo, 24);
    assert.equal(good.capacity, 4);
    const late = assess(8, 1, 1, 5).result;
    assert.equal(late.demo, 25);
    assert.equal(late.variance, -2);
    assert.ok(late.developmentLate);
    const rework = assess(9, 1, 2, 5).result;
    assert.equal(rework.demo, 25);
    assert.equal(rework.effortDelta, 2);
    assert.equal(assess(9, 0, 5, 1, 16).result.demo, 25);
    assert.ok(assess(8, 1, 1, 5, 12).result.overCapacity);
    assert.equal(assess(7, 2, 0, 9, 12).result.finish, 18);
    assert.equal(assess(5, 1, 0, 9, 11).result.finish, 17);
});

import {
    recordEffort,
    recoveryPlan,
} from '../../resources/js/composables/engineeringForecast.ts';
import {
    readReports,
    writeReports,
    clearReports,
} from '../../resources/js/lib/engineeringReports.ts';
const report13 = [
    { actual: 7, remaining: 2 },
    { actual: 1, remaining: 4 },
];
const report14 = [
    { actual: 8, remaining: 1 },
    { actual: 1, remaining: 5 },
];
test('compares saved forecasts chronologically and validates corrections against both neighbors', () => {
    const latest = recordEffort(plan, [], 14, report14);
    const history = recordEffort(plan, latest, 13, report13);
    assert.deepEqual(
        history.map((r) => r.demo),
        [24, 25],
    );
    assert.equal(recordEffort(plan, history, 14, report14).length, 2);
    assert.throws(() =>
        recordEffort(plan, history, 13, [
            { actual: 5, remaining: 2 },
            report13[1],
        ]),
    );
    assert.throws(() =>
        recordEffort(plan, history, 15, [
            { actual: 7, remaining: 1 },
            { actual: 3, remaining: 3 },
        ]),
    );
    assert.throws(() =>
        recordEffort(plan, history, 14, [
            { actual: 12, remaining: 0 },
            report14[1],
        ]),
    );
});
test('requires verified savings within activity, time and effort limits, leaving historical forecasts intact', () => {
    const original = structuredClone(report14);
    assert.equal(recoveryPlan(14, report14, [0, 0]).gap, 2);
    assert.equal(recoveryPlan(14, report14, [0, 1]).feasible, false);
    assert.equal(recoveryPlan(14, report14, [2, 0]), null);
    const trial = recoveryPlan(14, report14, [0, 2]);
    assert.equal(trial.feasible, true);
    assert.deepEqual(trial.split, [
        { month: 15, dev: 1, docs: 1 },
        { month: 16, dev: 0, docs: 2 },
    ]);
    assert.deepEqual(report14, original);
    assert.equal(
        recoveryPlan(
            14,
            [
                { actual: 10, remaining: 0 },
                { actual: 2, remaining: 4 },
            ],
            [0, 0],
        ).gap,
        1,
    );
});
test('browser persistence isolates projects, detects stale writes and clears only engineering reports', () => {
    const store = {
        getItem(key) {
            return this[key] ?? null;
        },
        setItem(key, value) {
            this[key] = value;
        },
        removeItem(key) {
            delete this[key];
        },
        other: 'keep',
    };
    const previous = Object.getOwnPropertyDescriptor(
        globalThis,
        'localStorage',
    );
    Object.defineProperty(globalThis, 'localStorage', {
        configurable: true,
        value: store,
    });
    try {
        const history = recordEffort(plan, [], 14, report14);
        writeReports('one', [], history);
        assert.deepEqual(readReports('one'), history);
        assert.deepEqual(readReports('two'), []);
        assert.throws(() => writeReports('one', [], history));
        clearReports();
        assert.deepEqual(readReports('one'), []);
        assert.equal(store.other, 'keep');
    } finally {
        if (previous)
            Object.defineProperty(globalThis, 'localStorage', previous);
        else delete globalThis.localStorage;
    }
});
