import assert from 'node:assert/strict';
import test from 'node:test';
import {
    dayZeroSheet,
    openingSheet,
} from '../../resources/js/composables/dayZero.ts';

test('Day 0 reveals the goal before planned work and preserves the original example', () => {
    const text = (x, y, text) => ({ tag: 'text', attrs: { x, y }, text });
    const elements = [
        text(95, 75, 'Project Objective:'),
        text(175, 75, 'Grow orders'),
        text(651, 57, 'Day 1 of 30'),
        text(355, 481, 'Launch tasks'),
        {
            ...text(47, 562, 'Launch store'),
            attrs: { x: 47, y: 562, transform: 'rotate(-90)' },
        },
        { tag: 'circle', attrs: { cx: 44, cy: 103, fill: 'none' } },
        { tag: 'rect', attrs: { x: 353, y: 101, fill: 'none' } },
        text(626, 106, 'A/R'),
        text(110, 330, 'Late replies'),
        text(154, 537, 'Opening plan'),
    ];
    const initial = structuredClone(elements);
    const sheet = dayZeroSheet(elements);
    assert.deepEqual(
        sheet.map((item) => item.step),
        [0, 1, 1, 2, 3, 4, 5, 6, 7, 8],
    );
    assert.equal(sheet[2].text, 'Day 0 of 30');
    assert.equal(sheet[5].attrs.fill, 'none');
    assert.equal(sheet[6].attrs.fill, 'none');
    assert.deepEqual(elements, initial);
});

test('personalized Day 0 print changes only the date and keeps the original Day 1 plan', () => {
    const marks = [
        { tag: 'text', attrs: { x: 651, y: 57 }, text: 'Day 1 of 10' },
        { tag: 'text', attrs: { x: 346, y: 57 }, text: 'Day 1 of 10' },
        { tag: 'text', attrs: { x: 110, y: 112 }, text: 'Day 1 of 10' },
    ];
    const sheet = openingSheet(marks);
    assert.deepEqual(
        sheet.map((item) => item.text),
        ['Day 0 of 10', 'Day 1 of 10', 'Day 1 of 10'],
    );
    assert.equal(marks[0].text, 'Day 1 of 10');
    assert.equal(sheet[0].attrs.fill, '#103e36');
});
