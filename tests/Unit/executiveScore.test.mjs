import assert from 'node:assert/strict';
import test from 'node:test';
import { executiveScore } from '../../resources/js/composables/executiveScore.ts';
import {
    planScoreboard,
    storeScoreboard,
} from '../../resources/js/composables/executionScoreboard.ts';
const store = (day, current, replies, forecast) =>
    executiveScore(
        storeScoreboard(
            [
                { current: 8, target: 8 },
                { current: replies, target: 45 },
                { current, target: 100 },
            ],
            day,
            40,
            50,
        ),
        forecast,
        false,
    );
test('store distinguishes missing benchmark, missed checkpoint and projected miss', () => {
    assert.equal(store(1, 0, 0, null).state, 'No checkpoint');
    assert.equal(store(14, 24, 30, 51).state, 'Off target');
    assert.equal(store(21, 49, 45, 81).state, 'At risk');
    assert.equal(store(14, 40, 45, 110).state, 'On track');
});
test('completed outcome does not hide qualification gaps or open board actions', () => {
    const plan = {
        day: 21,
        days: 21,
        dashboard: [
            { label: 'Packages', current: 3, target: 3 },
            { label: 'Kits', current: 9, target: 10 },
        ],
        leads: ['Kits'],
        outcome: 'Packages',
        checks: [],
        ends: [],
        complete: 0,
    };
    const scores = () => planScoreboard(plan);
    assert.equal(executiveScore(scores(), null, true).state, 'Needs action');
    plan.dashboard[1].current = 10;
    const actions = [
        { owner: 'QA', due: '2027-01-04' },
        { owner: 'Engineering', due: '2026-12-28' },
        { owner: 'Other', due: '2026-12-15', closedOn: '2026-12-14' },
    ];
    assert.equal(
        executiveScore(scores(), null, true, actions).open.owner,
        'Engineering',
    );
    assert.equal(executiveScore(scores(), null, true).state, 'Target reached');
});
