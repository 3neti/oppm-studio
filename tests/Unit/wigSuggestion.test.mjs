import assert from 'node:assert/strict';
import test from 'node:test';
import {
    goalPreview,
    wigSuggestion,
} from '../../resources/js/composables/wigSuggestion.ts';

test('turns a sales goal into a measure and asks for the unknown starting count', () => {
    assert.deepEqual(wigSuggestion('I want to sell 100 shirts in 30 days'), {
        measure: 'Shirts sold',
        target: 100,
        days: 30,
        question: 'How many shirts have you sold so far?',
        summary: 'You’re aiming for 100 shirts sold in 30 days.',
    });
    assert.equal(
        wigSuggestion('  SELL  1,200 cotton shirts within 14 days! ').target,
        1200,
    );
    assert.equal(
        wigSuggestion('Plant 60 trees by day 10.').measure,
        'Trees planted',
    );
    assert.equal(wigSuggestion('Deliver 5 boxes in 1 day').days, 1);
});
test('leaves ambiguous, incomplete or unsupported values for manual entry', () => {
    for (const goal of [
        'Sell 10 shirts',
        'Sell 2 shirts in 30',
        'Sell 10 shirts in 40 days',
        'Sell 0 shirts in 5 days',
        'Sell 10 shirts and hats in 5 days',
        'Sell 10 shirts per day in 5 days',
        'Sell 3 shirts for $100 in 2 days',
        'Sell 1,00 shirts in 30 days',
        'Grow from 12 to 60 trees in 10 days',
        'Sell 40 custom embroidered shirts in 10 days',
    ]) {
        assert.equal(wigSuggestion(goal), null, goal);
    }
});

test('landing preview reveals partial targets without assuming a deadline', () => {
    assert.equal(goalPreview('  '), null);
    assert.equal(goalPreview('I want to sell').target, undefined);
    assert.equal(goalPreview('I want to sell 100').target, 100);
    assert.equal(
        goalPreview('I want to sell 100 shirts').measure,
        'Shirts sold',
    );
    assert.equal(
        goalPreview('I want to sell 100 shirts in 30').days,
        undefined,
    );
    assert.equal(goalPreview('I want to sell 100 shirts in 30 days').days, 30);
    assert.equal(
        goalPreview('I want to sell 100 shirts in 37 days').days,
        undefined,
    );
});
