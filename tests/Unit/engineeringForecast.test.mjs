import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { load } from 'js-yaml';
import {
    engineeringPlan,
    approveRecovery,
    trackRecovery,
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

test('approves only feasible recovery from the latest saved report with owners and a verification basis', () => {
    const history = recordEffort(plan, [], 14, report14);
    const approve = (savings, owners = ['EN', 'QA'], entries = report14) =>
        approveRecovery(history, 14, entries, savings, owners, 'Verify reuse');
    assert.throws(() => approve([0, 1]));
    assert.throws(() => approve([0, 2], ['', 'QA']));
    assert.throws(() => approve([0, 2], undefined, report13));
    const approved = approve([0, 2]);
    assert.equal(history[0].approval, undefined);
    assert.deepEqual(approved[0].approval.owners, ['EN', 'QA']);
    assert.equal(approved[0].demo, 25);
    assert.throws(() => recordEffort(plan, approved, 14, report14));
    assert.throws(() =>
        approveRecovery(approved, 14, report14, [0, 2], ['EN', 'QA'], 'repeat'),
    );
    assert.equal(trackRecovery(approved).updated, false);
});
test('tracks savings against original estimate and distinguishes forecast recovery, delivery and missed work', () => {
    const approved = approveRecovery(
        recordEffort(plan, [], 14, report14),
        14,
        report14,
        [0, 2],
        ['EN', 'QA'],
        'Verify reuse',
    );
    const follow = recordEffort(plan, approved, 15, [
        { actual: 9, remaining: 0 },
        { actual: 2, remaining: 2 },
    ]);
    const mid = trackRecovery(follow);
    assert.equal(mid.status, 'M24 back on forecast');
    assert.equal(mid.complete, false);
    assert.deepEqual(mid.phases[0].actual, [1, 1]);
    assert.equal(mid.phases[1].actual, null);
    const finish = trackRecovery(
        recordEffort(plan, follow, 16, [
            { actual: 9, remaining: 0 },
            { actual: 4, remaining: 0 },
        ]),
    );
    assert.equal(finish.complete, true);
    assert.equal(finish.savings, 2);
    assert.deepEqual(finish.phases[1].actual, [0, 2]);
    const slipped = trackRecovery(
        recordEffort(plan, approved, 16, [
            { actual: 9, remaining: 0 },
            { actual: 4, remaining: 2 },
        ]),
    );
    assert.equal(slipped.status, 'Month 24 still at risk');
    assert.equal(slipped.savings, 0);
    assert.equal(slipped.phases[1].actual, null);
});

import { recoverySheet } from '../../resources/js/composables/recoverySheet.ts';
test('renders approved and reported effort from the latest report without exposing approval notes', () => {
    const history = approveRecovery(
        recordEffort(plan, [], 14, report14),
        14,
        report14,
        [0, 2],
        ['Design lead (EN)', 'Reviewer (QA)'],
        'Private notes',
    );
    const follow = recordEffort(plan, history, 15, [
        { actual: 9, remaining: 0 },
        { actual: 2, remaining: 2 },
    ]);
    const finish = recordEffort(plan, follow, 16, [
        { actual: 9, remaining: 0 },
        { actual: 4, remaining: 0 },
    ]);
    const marks = recoverySheet(trackRecovery(finish), 15, 3);
    const text = marks.map((m) => m.text).join(' ');
    assert.match(text, /EN.*M15 1\/1.*QA.*M16 2\/2/);
    assert.match(text, /M25 to M24/);
    assert.match(text, /13 \/ 15/);
    assert.doesNotMatch(text, /Private notes/);
    assert.deepEqual(recoverySheet(null, 15, 3), []);
    assert.ok(
        recoverySheet(trackRecovery(finish), 15, 4).every((m) => m.y < 529),
    );
});

import { recoveryBriefing } from '../../resources/js/composables/recoveryBriefing.ts';
test('recovery briefing separates seven public headlines from the private verification cue and follows latest actuals', () => {
    const guide = {
        stops: Array.from({ length: 7 }, (_, i) => ({
            regions: [],
            label: String(i),
        })),
    };
    const approved = approveRecovery(
        recordEffort(plan, [], 14, report14),
        14,
        report14,
        [0, 2],
        ['Design lead (EN)', 'Reviewer (QA)'],
        'Private verification note',
    );
    const brief = (history) =>
        recoveryBriefing(
            guide,
            trackRecovery(history),
            draft.risks.map((r) => r.item),
            null,
        );
    assert.match(brief(approved).notes.takeaway, /Awaiting first/);
    const follow = recordEffort(plan, approved, 15, [
        { actual: 9, remaining: 0 },
        { actual: 2, remaining: 2 },
    ]);
    assert.match(brief(follow).audience[3], /Estimated/);
    const finish = (remaining) =>
        brief(
            recordEffort(plan, follow, 16, [
                { actual: 9, remaining: 0 },
                { actual: 4, remaining },
            ]),
        );
    const recovered = finish(0);
    assert.equal(recovered.guide.lessons.length, 4);
    assert.equal(recovered.audience.length, 7);
    assert.match(recovered.guide.stops[1].headline, /M25 → M24/);
    assert.match(recovered.audience[3], /Reported savings of 2/);
    assert.match(recovered.audience[5], /Design lead.*Reviewer/);
    assert.match(recovered.guide.stops[3].cue, /Private verification/);
    assert.doesNotMatch(
        JSON.stringify([
            recovered.audience,
            recovered.guide.stops.map((s) => s.headline),
        ]),
        /Private verification/,
    );
    assert.match(finish(2).notes.decision, /move.*M25/);
    assert.equal(guide.stops[0].headline, undefined);
});
