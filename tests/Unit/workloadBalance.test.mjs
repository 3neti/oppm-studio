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
