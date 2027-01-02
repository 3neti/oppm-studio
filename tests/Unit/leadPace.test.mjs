import assert from 'node:assert/strict';
import test from 'node:test';
import { leadPace } from '../../resources/js/composables/leadPace.ts';
test('80 more shirts in 30 days needs twenty days of three and ten days of two', () => {
    assert.deepEqual(leadPace(20, 100, 30), {
        remaining: 80,
        average: 80 / 30,
        low: 2,
        extra: 20,
        regular: 10,
    });
});
test('whole units add up for every duration, including sparse and met goals', () => {
    for (let days = 1; days <= 36; days++) {
        for (const start of [0, 1, 20, 99, 100, 110]) {
            const { low, regular, extra } = leadPace(start, 100, days);
            assert.equal(regular + extra, days);
            assert.equal(
                regular * low + extra * (low + 1),
                Math.max(100 - start, 0),
            );
        }
    }
    assert.equal(leadPace(0, 100, 0), null);
    assert.equal(leadPace(0, undefined, 30), null);
});
