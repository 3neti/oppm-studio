import assert from 'node:assert/strict';
import test from 'node:test';
import { documentReference } from '../../resources/js/composables/documentReference.ts';
const ref = (query) =>
    documentReference(
        '3neti R&D OPC',
        'FASTrAC | Task 7 | Day 21 simulation',
        new URLSearchParams(query),
        '2026-12-28',
    );
test('references reflect the reviewed period and document, independent of appearance', () => {
    assert.equal(
        ref('book_from=2026-12-21&book_to=2026-12-28'),
        '3NETI-FAST-T7-BOOK-261221-261228',
    );
    assert.equal(
        ref('meeting=2026-12-21&packet=1&historical=1'),
        '3NETI-FAST-T7-PKT-20261221',
    );
    assert.equal(
        ref('meeting=2026-12-28&packet=1'),
        '3NETI-FAST-T7-LIVE-PKT-20261228',
    );
    assert.equal(
        ref('meeting=2026-12-28&packet=0'),
        '3NETI-FAST-T7-LIVE-SUM-20261228',
    );
    assert.equal(ref('size=A3'), '3NETI-FAST-T7-OPPM-20261228');
    assert.equal(ref('size=A3'), ref('size=A4&appearance=monochrome'));
});
test('projects without reviews use the UTC export date and safe codes', () => {
    const id = documentReference('東京', '住宅', new URLSearchParams());
    assert.match(id, /^[A-Z0-9-]{1,32}$/);
    assert.ok(
        id.endsWith(new Date().toISOString().slice(0, 10).replaceAll('-', '')),
    );
});
test('weekly reviews have a dated reference distinct from board summaries', () => {
    assert.equal(ref('weekly=2027-01-04'), '3NETI-FAST-T7-WKS-20270104');
});
test('weekly packet references distinguish packets from summaries', () => {
    assert.equal(
        ref('weekly=2027-01-04&weekly_packet=1'),
        '3NETI-FAST-T7-WRP-20270104',
    );
    assert.equal(
        ref('weekly=2027-01-04&weekly_packet=0'),
        ref('weekly=2027-01-04'),
    );
});
