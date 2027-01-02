import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import Ajv from 'ajv';
import { JSON_SCHEMA, load } from 'js-yaml';
import {
    authoringPrompt,
    guidePath,
    schemaPath,
} from '../../resources/js/composables/authoringPrompt.ts';

const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const guide = read('public' + guidePath);
const schema = JSON.parse(read('public' + schemaPath));
const validate = new Ajv({ allErrors: true, format: 'full' }).compile(schema);
const parse = (text) => load(text, { schema: JSON_SCHEMA });
const sample = (name) =>
    parse(read('public/agents/examples/v1/' + name + '.yaml'));

for (const [name, periods] of Object.entries({
    shirts: 30,
    housing: 30,
    'web-app': 6,
    'shirts-12-months': 12,
    'housing-18-months': 18,
})) {
    test('schema accepts ' + name + ' and guide links to it', () => {
        const doc = sample(name);
        assert.ok(guide.includes('examples/v1/' + name + '.yaml'));
        assert.equal(doc.oppm.timeline.periods, periods);
        assert.ok(validate(doc), JSON.stringify(validate.errors));
    });
}

test('agent prompt includes a valid starter and multi-period guidance', () => {
    const starter = read('resources/oppm/studio_example.yaml');
    assert.ok(validate(parse(starter)), JSON.stringify(validate.errors));
    const prompt = authoringPrompt(starter);
    assert.ok(prompt.endsWith(starter.trim()));
    assert.match(prompt, /18 monthly periods/);
    assert.match(prompt, /checkpoints/);
    assert.ok(guide.includes('..' + schemaPath));
});
test('invalid structures, unsafe additions and incompatible calendar choices fail', () => {
    for (const change of [
        (d) => (d.signature = 'test'),
        (d) => (d.oppm.unknown = true),
        (d) => (d.oppm.timeline.period_days = 3),
        (d) => (d.oppm.timeline.periods = 37),
        (d) => (d.oppm.header.date = 'Day 0 of 30'),
        (d) => (d.oppm.summary = { 'Risk A': 'reserved' }),
        (d) => (d.oppm.summary = { Progress: 'x'.repeat(101) }),
        (d) => (d.oppm.dashboard[0].current = '20'),
        (d) => (d.oppm.initiatives[0].completed_periods = [1, 1]),
        (d) => (d.oppm.initiatives[0].raci = { PL: 'Responsible' }),
        (d) => (d.oppm.risks[0].status = 'maybe'),
        (d) => (d.oppm.execution.lead_metric = 'Product posts'),
        (d) => delete d.oppm.execution.checkpoints[0].target,
    ]) {
        const doc = sample('shirts');
        change(doc);
        assert.equal(validate(doc), false, String(change));
    }

    const monthly = sample('housing-18-months');
    monthly.oppm.timeline.end_date = '2028-02-30';
    assert.equal(validate(monthly), false);
    monthly.oppm.timeline.end_date = '2028-06-30';
    delete monthly.oppm.timeline.start_date;
    assert.equal(validate(monthly), false);
});
