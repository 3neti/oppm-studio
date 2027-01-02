import assert from 'node:assert/strict';
import test from 'node:test';
import {
    balanceAdvice,
    balanceOptions,
    balancePrompt,
} from '../../resources/js/composables/workloadBalance.ts';

const team = [
    { name: 'Lina Cruz', code: 'LC', role: 'Project Leader' },
    { name: 'Sam Lee', code: 'SL', role: 'Investor Liaison' },
    { name: 'Ana Lim', code: 'AL', role: 'Test Lead' },
];
const title = 'Agree on investor expectations';
function row(from, to, owners = {}) {
    return {
        title,
        from,
        to,
        owners,
        valid: true,
        status: 'accepted',
        periods: Array.from({ length: to - from + 1 }, (_, i) => from + i),
    };
}
const options = (rows, limit = 1) =>
    balanceOptions(rows, 0, 'Lina Cruz', team, 9, limit);
const rows = [row(1, 3, { A: 'Lina Cruz', C: 'Ana Lim' }), row(3, 6)];
test('reassignment retains other roles, avoids conflicts and leaves the original unchanged', () => {
    const choices = options(rows);
    assert.deepEqual(
        choices.map((o) => o.id),
        ['R-SL', 'M-7-9', 'M-1-2'],
    );
    assert.deepEqual(choices[0].patch.owners, {
        R: 'Sam Lee',
        A: 'Lina Cruz',
        C: 'Ana Lim',
    });
    assert.equal(rows[0].owners.R, undefined);
    assert.deepEqual(choices[1].patch, { start_month: 7, end_month: 9 });
    assert.deepEqual(choices[2].patch, { start_month: 1, end_month: 2 });
});
test('checks the entire new schedule and excludes rejected tasks and unavailable owners', () => {
    assert.deepEqual(
        options([...rows, row(1, 1, { R: 'SAM LEE' }), row(8, 9)]).map(
            (o) => o.id,
        ),
        ['M-1-2'],
    );
    assert.deepEqual(
        options([rows[0], { ...rows[1], status: 'rejected' }]),
        [],
    );
    assert.deepEqual(options(rows, 2), []);
    assert.deepEqual(
        options([row(1, 1), row(1, 9)]).map((o) => o.id),
        ['R-SL', 'R-AL'],
    );
    assert.deepEqual(
        options([row(4, 6), row(4, 4)]).map((o) => o.id),
        ['R-SL', 'R-AL', 'M-1-3', 'M-5-7', 'M-5-6'],
    );
});
test('external AI can rank only listed changes and cannot supply patches', () => {
    const choices = options(rows);
    const prompt = balancePrompt(rows[0], choices, team, 1);
    assert.ok(
        prompt.includes('Investor Liaison') && !prompt.includes('Sam Lee'),
    );
    const advice = (id, t = title) =>
        balanceAdvice(
            JSON.stringify({
                title: t,
                recommendations: [
                    { id, reason: 'Match', patch: { start_month: 42 } },
                ],
            }),
            title,
            choices,
        );
    assert.equal(advice('R-SL').get('R-SL'), 'Match');
    assert.throws(() => advice('R-AL'));
    assert.throws(() => advice('M-1-2', 'Old task'));
    assert.equal(choices[0].patch.start_month, undefined);
});

test('personal limits override the default, and a candidate must cover the whole task', () => {
    const profiles = [
        { ...team[0], capacity: { basis: 'full-time', from: 1, to: 9, limit: 2 } },
        { ...team[1], capacity: { basis: 'part-time', from: 2, to: 9, limit: 1 } },
    ];
    const choices = () => balanceOptions(rows, 0, 'Lina Cruz', profiles, 9, 1).map(o => o.id);
    assert.deepEqual(choices(), []);
    profiles[0].capacity.limit = 1;
    assert.deepEqual(choices(), ['M-7-9', 'M-1-2']);
    profiles[1].capacity.from = 1;
    assert.ok(choices().includes('R-SL'));
    profiles[0].capacity.to = 6;
    assert.ok(!choices().includes('M-7-9'));
});

test('unavailable months trigger a warning even for one assignment and shifts stay within availability', () => {
    const profiles = [{ ...team[0], capacity: { basis: 'part-time', from: 4, to: 6, limit: 1 } }];
    const changes = balanceOptions([row(1,3)], 0, 'Lina Cruz', profiles, 9, 2);
    assert.deepEqual(changes.map(o=>o.id), ['M-4-6']);
});

test('hour budgets restrict owners and compressed schedules even within the task limit', () => {
    const estimates = [
        { ...row(1, 3), estimated_hours: 210 },
        { ...row(3, 6), estimated_hours: 440 },
    ];
    const profiles = team.map((member, i) => ({
        ...member,
        capacity: { from: 1, to: 9, limit: 2, monthly_hours: [160, 80, 60][i] },
    }));
    const ids = () => balanceOptions(estimates,0,'Lina Cruz',profiles,9,2).map(o=>o.id);
    assert.deepEqual(ids(),['R-SL','M-7-9','M-1-2']);
    estimates[0].estimated_hours = 360;
    assert.deepEqual(ids(),['M-7-9']);
    estimates[0].estimated_hours = 150;
    assert.deepEqual(ids(),[]);
});
test('unverified capacity and incomplete candidate estimates do not count as free hours', () => {
    const profiles = team.map((person,i)=>i?person:{...person,capacity:{from:1,to:9,limit:2,monthly_hours:20}});
    profiles[1].capacity={from:1,to:9,limit:2,monthly_hours:80};
    const tasks=[{...row(1,3),estimated_hours:120},row(2,4,{R:'Sam Lee'})];
    assert.deepEqual(balanceOptions(tasks,0,'Lina Cruz',profiles,9,2),[]);
});
