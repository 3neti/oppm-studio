import assert from 'node:assert/strict';
import test from 'node:test';
import { executiveChange } from '../../resources/js/composables/executiveChange.ts';

const report = {
    script: 'We completed 7 more tasks. Funding rose by $75,000 to $125,000. Kits rose from 8 to 9. Hardware delivery is resolved. DRE clarification remains open.',
    metrics: {
        Progress: [
            { label: 'Completed tasks', current: 10, baseline: 3, delta: 7 },
        ],
        Dashboard: [
            {
                label: 'Total received',
                unit: 'usd',
                baseline: 50000,
                current: 125000,
                delta: 75000,
            },
            {
                label: 'Qualified kits',
                unit: 'count',
                baseline: 8,
                current: 9,
                delta: 1,
            },
        ],
    },
    actions: [
        {
            owner: 'Engineering',
            change: 'Carried forward',
            action: 'File evidence.',
            due: '2026-12-28',
        },
    ],
    resolvedRisks: ['Hardware delivery'],
    immediateRisks: ['DRE clarification'],
    sheetChanged: true,
};
test('opening uses archived deltas and keeps private follow-up separate', () => {
    const result = executiveChange(report, '2026-12-21', '2026-12-28', true);
    assert.equal(result.script, report.script);
    assert.match(result.audience, /\+7 completed tasks/);
    assert.match(result.audience, /\+\$75,000/);
    assert.match(result.audience, /Qualified kits \+1/);
    assert.match(result.script, /Hardware delivery.*DRE clarification/i);
    assert.match(result.period, /Reconstructed/);
    assert.match(result.accountability[0], /Engineering/);
    assert.doesNotMatch(result.audience, /Engineering|DRE|File evidence/);
});
test('missing baseline and unchanged metrics do not imply progress', () => {
    const result = executiveChange(
        {
            ...report,
            metrics: {
                Dashboard: [
                    { label: 'New', baseline: null, current: 100, delta: null },
                ],
            },
            resolvedRisks: [],
            immediateRisks: [],
            sheetChanged: false,
            script: 'The OPPM was unchanged.',
        },
        'a',
        'b',
        false,
    );
    assert.equal(result.audience, '');
    assert.match(result.script, /unchanged/);
});
