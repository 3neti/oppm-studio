import assert from 'node:assert/strict';
import test from 'node:test';
import { comparedRevisions } from '../../resources/js/lib/revisionArchive.ts';

test('revision panels follow selection order and return the original snapshots', () => {
    const rows = [1, 2, 4].map((revision) => ({
        revision,
        blob: new Blob([String(revision)]),
    }));
    const pair = comparedRevisions(rows, 4, 1);
    assert.equal(pair[0], rows[2]);
    assert.equal(pair[1], rows[0]);
    assert.deepEqual(comparedRevisions(rows, 2, 2), [rows[1]]);
    assert.deepEqual(comparedRevisions([], 1, 2), []);
});
