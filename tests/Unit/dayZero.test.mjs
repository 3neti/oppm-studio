import assert from 'node:assert/strict';
import test from 'node:test';
import {
    dayZeroReview,
    riskReveal,
    taskReveal,
    landingSheet,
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

test('landing preview replaces demo data and redraws the timeline without mutating the demo', () => {
    const demo = [
        {
            tag: 'line',
            attrs: { x1: 359.625, x2: 359.625, y1: 96, y2: 311.25 },
        },
        { tag: 'text', attrs: { x: 175, y: 75 }, text: 'Example' },
    ];

    for (const days of [undefined, 1, 7, 30, 36]) {
        const marks = landingSheet(demo, {
            goal: 'Sell 100 shirts',
            target: 100,
            measure: 'Shirts sold',
            days,
        });
        assert.equal(marks.filter((m) => m.attrs.transform).length, days ?? 0);
        assert.equal(
            marks.filter((m) => m.tag === 'line').length,
            2 * ((days ?? 1) - 1),
        );
        assert.ok(!marks.some((m) => m.text === 'Example'));
        assert.ok(marks.some((m) => m.text === '100'));
    }

    assert.equal(demo[1].text, 'Example');
});

test('only the changed task is traced, from its objective through scheduled squares in date order', () => {
    const marks = [
        { tag: 'circle', attrs: { cx: 45, cy: 150 } },
        { tag: 'circle', attrs: { cx: 76, cy: 257 } },
        { tag: 'text', attrs: { x: 110, y: 259.7 }, text: 'Publish a post' },
        { tag: 'rect', attrs: { x: 365, y: 254.5, width: 5, height: 5 } },
        { tag: 'rect', attrs: { x: 356, y: 254.5, width: 5, height: 5 } },
        { tag: 'rect', attrs: { x: 356, y: 147.5, width: 5, height: 5 } },
        { tag: 'circle', attrs: { cx: 76, cy: 329 } },
        { tag: 'rect', attrs: { x: 249, y: 254.5, width: 5, height: 5 } },
    ];
    assert.deepEqual(taskReveal(marks, [1]), [
        { center: 257, labels: [2], circles: [1], squares: [4, 3] },
    ]);
    assert.deepEqual(taskReveal(marks, [2]), []);
    assert.deepEqual(taskReveal(marks, []), []);
});

test('a risk reveals only its linked marks even when the earlier deadline sorts first', () => {
    const text = (x, y, text) => ({ tag: 'text', attrs: { x, y }, text });
    const marks = [
        text(97, 330, 'A'),
        text(97, 339.75, 'B'),
        text(110, 339.75, 'Assets missing'),
        { tag: 'circle', attrs: { cx: 76, cy: 337.15 } },
        text(624, 339.75, 'A'),
        text(700, 339.75, 'R'),
        text(97, 547, 'Risk B'),
        text(154, 547, 'Day 2'),
        text(97, 556.75, 'Risk A'),
        { tag: 'rect', attrs: { x: 621.5, y: 332.25 } },
        { tag: 'rect', attrs: { x: 94, y: 539.5 } },
    ];
    assert.deepEqual(riskReveal(marks, 'B'), {
        row: [1, 2],
        impact: [3],
        roles: [4, 5, 9],
        summary: [6, 7, 10],
    });
    assert.equal(riskReveal(marks, 'C'), null);
    assert.deepEqual(riskReveal(marks.slice(0, 6), 'A').summary, []);
});

test('Day 0 highlights follow the plan and prioritize the earliest risk review', () => {
    const plan = {
        goal: 'Sell shirts',
        measure: 'Shirts sold',
        days: 30,
        baseline: 20,
        target: 100,
        names: ['Ana', 'Ben', 'Cara'],
        tasks: ['Follow up', 'Post'].map((title, i) => ({
            title,
            owner: i + 1,
            start: 1,
            end: 30,
            lead: title,
        })),
        risks: [
            { title: 'Prospects', day: 3 },
            { title: 'Photos', day: 2 },
        ],
        forecast: 'Check on Day 14',
    };
    const review = dayZeroReview(plan);
    assert.equal(
        review.summary,
        '30 days. 2 daily commitments. 80 shirts to go.',
    );
    assert.deepEqual(
        review.scenes.map((s) => s.title),
        [
            'Your goal',
            'Scoreboard',
            'Scheduled work',
            'Accountability',
            'Risks',
            'Summary & Forecast',
        ],
    );
    assert.match(review.scenes[4].detail, /Day 2.*Photos/);
    assert.equal(plan.risks[0].day, 3);
    const short = dayZeroReview({
        ...plan,
        days: 1,
        baseline: 100,
        risks: [],
        tasks: [plan.tasks[0]],
    });
    assert.equal(short.scenes.length, 5);
    assert.equal(short.summary, '1 day. 1 scheduled task. Target reached.');
});
