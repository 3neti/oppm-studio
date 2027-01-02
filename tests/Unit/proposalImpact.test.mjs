import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { load } from 'js-yaml';
const read = (file) =>
    readFileSync(new URL('../../' + file, import.meta.url), 'utf8');
const source = load(
    read('public/agents/examples/v1/briefs/flying-bicycle-proposal.yaml'),
).proposal;
const response = read('resources/oppm/flying-bicycle-month-24.json');
const example = JSON.parse(response);
import { proposalImpact } from '../../resources/js/composables/proposalImpact.ts';
import { reviewRows } from '../../resources/js/composables/proposalReview.ts';
import { scheduleSlots } from '../../resources/js/composables/scheduleRefinement.ts';

test('Month 24 shows compressed work, overlapping design capacity and no clearance buffer without changing dates', () => {
    const rows = reviewRows(source);
    const copy = structuredClone(rows);
    const result = proposalImpact(rows, scheduleSlots(rows), example, true);
    assert.deepEqual(rows, copy);
    assert.deepEqual(
        result.compressed.map((t) => t.rate),
        [1.5, 1.5, 1.5, 1.5, 2, 2, 2],
    );
    const design = result.resources.find((r) => r.code === 'EN');
    assert.equal(design.prior.load, 2);
    assert.deepEqual(design.next, {
        month: 13,
        end: 14,
        ids: 'T7 + T8',
        load: 3,
    });
    assert.equal(result.last, 25);
    assert.match(result.warnings.join(' '), /M18.*M25/);
});
test('accounts for rejected tasks, changed assignments and project-specific dependencies', () => {
    const rows = reviewRows(source);
    rows.initiatives[7].decision = 'Rejected';
    rows.initiatives[6].item.raci = { PL: 'A' };
    const slots = scheduleSlots(rows);
    const result = proposalImpact(rows, slots, example, false);
    assert.equal(result.compressed.length, 6);
    assert.equal(
        result.resources.some((r) => r.code === 'PL'),
        false,
    );
    assert.deepEqual(result.warnings, [
        'T7 has no responsible role. Assign one before estimating capacity.',
    ]);
    const conflict = example.map((c) =>
        c.id === 'T10' ? { ...c, after: [18, 20] } : c,
    );
    assert.match(
        proposalImpact(rows, slots, conflict, true).warnings.join(' '),
        /Possible conflict/,
    );
});
