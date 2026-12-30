import assert from 'node:assert/strict';
import test from 'node:test';
import { reviewPacket } from '../../resources/js/composables/aiReview.ts';

const revision = '1234567890abcdef';
const plan = {
    revision,
    header: { project: 'Demo', day: 3 },
    days: 10,
    milestones: ['', 'Review'],
    roles: [],
    groups: [{ id: 'G1', short_label: 'Pilot' }],
    rows: [{ title: 'Build' }],
    risks: [{ id: 'F', title: 'Delay', summary: 'PRIVATE old note' }],
    summary: [
        {
            heading: 'Risk F',
            commentary: 'Live review',
            note: 'PRIVATE inactive note',
            manual_forecast: false,
        },
    ],
    dashboard: [{ label: 'Kits', current: 2, target: 5 }],
    snapshot: 'PRIVATE state',
    measures: [{ label: 'PRIVATE hidden metric' }],
};
const finding = { ref: 'risk-1', evidence: 'Delay', action: 'Confirm timing' };
const { prompt, parse } = reviewPacket(plan);
test('review copies only active commentary and displayed plan fields', () => {
    assert.doesNotMatch(prompt, /PRIVATE/);
    assert.match(prompt, /Live review/);
    assert.match(prompt, /Kits/);
});
test('only valid recommendations link to local inspector rows', () => {
    const findings = ['task', 'risk', 'objective', 'forecast', 'metric'].map(
        (kind) => ({ ...finding, ref: kind + '-1' }),
    );
    const result = parse(JSON.stringify({ revision, findings }));
    assert.deepEqual(
        result.map((item) => item.label),
        ['Task 1', 'Risk F', 'G1', 'Forecast', 'Metric 1'],
    );
    assert.ok(result.every((item) => item.index === 0));
});
test('rejects stale, malformed, excessive or misdirected findings', () => {
    assert.throws(() => parse('invalid'));
    assert.throws(() =>
        parse(JSON.stringify({ revision: 'old', findings: [] })),
    );

    for (const findings of [
        [null],
        [{ ...finding, ref: 'risk-2' }],
        [{ ...finding, action: '' }],
        [{ ...finding, action: 'x'.repeat(321) }],
        Array(7).fill(finding),
    ]) {
        assert.throws(() => parse(JSON.stringify({ revision, findings })));
    }
});
