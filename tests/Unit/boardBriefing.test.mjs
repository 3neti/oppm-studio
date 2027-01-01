import assert from 'node:assert/strict';
import test from 'node:test';
import { boardBriefing } from '../../resources/js/composables/boardBriefing.ts';
import { executionGuide } from '../../resources/js/composables/executionGuide.ts';

function prepare() {
    const dashboard = [
        { label: 'Reports', current: 3, target: 3 },
        { label: 'Tests', current: 8, target: 10 },
    ];

    return {
        header: { day: 21, objective: 'Release' },
        days: 21,
        roles: [],
        risks: [],
        summary: [],
        currentStats: { complete: 0 },
        comparison: {},
        rows: [{ completed_months: [], start_month: 1, end_month: 2 }],
        execution: {
            outcome: 'Reports',
            leads: ['Tests'],
            decision: 'Original question?',
        },
        dashboard,
        weeklyReviews: [
            {
                date: '2026-12-17',
                scoreboard: dashboard.map((m) => ({ ...m, current: 1 })),
                commitments: [
                    { owner: 'A', action: 'First' },
                    { owner: 'B', action: 'PRIVATE' },
                ],
                results: ['Done', 'Done'],
            },
            {
                date: '2026-12-21',
                cutoff: 'Day 21',
                next: '2026-12-28',
                scoreboard: structuredClone(dashboard),
                commitments: [],
                results: ['Done', 'Missed'],
            },
        ],
    };
}
test('ties a met outcome to an open lead gap and the correct previous owner without changing the map', () => {
    const plan = prepare(),
        guide = executionGuide(plan),
        original = structuredClone(guide);
    const b = boardBriefing(plan, guide);
    assert.match(b.takeaway, /2 short.*100% to 50%/);
    assert.match(b.notes[3].script, /1 task remains/);
    assert.match(b.decision, /sign off/);
    assert.equal(b.original, plan.execution.decision);
    assert.deepEqual(b.missed, ['Missed · B — PRIVATE']);
    assert(!JSON.stringify(b.notes.map((s) => s.headline)).includes('PRIVATE'));
    assert.deepEqual(guide, original);
    assert.equal(b.stale, false);
});
test('distinguishes live changes and missing observations from historical movement', () => {
    const plan = prepare();
    plan.dashboard[0].current = 2;
    plan.weeklyReviews[0].scoreboard[1].currency = true;
    plan.weeklyReviews[1].results = [];
    const b = boardBriefing(plan, executionGuide(plan));
    assert(b.stale);
    assert.match(b.notes[2].script, /lacks comparable/);
    assert.match(b.notes[5].script, /No commitments/);
    assert.equal(b.decision, plan.execution.decision);
    plan.weeklyReviews.pop();
    assert.equal(boardBriefing(plan, executionGuide(plan)), null);
});
