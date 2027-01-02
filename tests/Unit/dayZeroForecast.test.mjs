import assert from 'node:assert/strict';
import test from 'node:test';
import {
    forecastReviewText,
    openingForecast,
} from '../../resources/js/composables/dayZeroForecast.ts';
const plan = (total) =>
    openingForecast(
        'Shirts sold',
        20,
        100,
        30,
        ['follow-ups', 'product posts'].map((lead) => ({
            lead,
            start: 1,
            end: 30,
        })),
        total,
    );
test('Day 14 recovery keeps hypothetical results out of the opening forecast', () => {
    const result = plan(45);
    assert.equal(result.checkpoint, 58);
    assert.equal(result.gap, 13);
    assert.equal(result.pace, 3.44);
    assert.equal(result.draft, plan(58).draft);
    assert.match(result.draft, /referrals and test a new post/);
    assert.equal(plan(58).gap, 0);
    assert.equal(plan(19).valid, false);
});
test('short plans have time to recover and respect print limits', () => {
    assert.equal(openingForecast('Units', 0, 1, 1, []), null);
    const result = openingForecast('x'.repeat(130), 0, 3, 5, []);
    assert.equal(result.day, 3);
    assert.ok(result.draft.length <= 160);
});

test('Plan Health skips only the opening snapshot label and preserves deadlines', () => {
    const draft = plan(45).draft;
    assert.ok(draft.startsWith('Day 0 · '));
    assert.equal(forecastReviewText(draft), draft.slice('Day 0 · '.length));
    assert.equal(forecastReviewText('Day 0 · Review Day 31'), 'Review Day 31');
    assert.equal(forecastReviewText('Review Day 0'), 'Review Day 0');
    assert.equal(forecastReviewText('Day 0 · Review Day 0'), 'Review Day 0');
});
