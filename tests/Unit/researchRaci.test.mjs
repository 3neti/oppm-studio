import assert from 'node:assert/strict';
import test from 'node:test';
import { applyRaci, parseRaci, raciPrompt, raciCoverage } from '../../resources/js/composables/researchRaci.ts';

const team = [
    { name: 'Lina Cruz', code: 'LC', role: 'Project Leader' },
    { name: 'Ana Lim', code: 'AML', role: 'Test Lead' },
];
const title = 'Collect test results';
const suggestions = [
    { role: 'R', code: 'AML', reason: 'Collect evidence' },
    { role: 'A', code: 'LC', reason: 'Own the review' },
];
const parse = (items = suggestions, roster = team, task = title) =>
    parseRaci(JSON.stringify({ team: roster, tasks: [{ title: task, suggestions: items }] }), team, [title])[0];

test('the handoff shares codes, roles and titles without roster names', () => {
    const prompt = raciPrompt(team, [title]);
    assert.ok(prompt.includes('Test Lead') && prompt.includes(title));
    assert.ok(!prompt.includes('Lina Cruz') && !prompt.includes('Ana Lim'));
});
test('only approved changes are staged and current assignments are preserved', () => {
    const owners = { R: 'Lina Cruz', I: 'Sam Lee' };
    assert.deepEqual(applyRaci(owners, team, parse(), { R: true, A: false }), { R: 'Ana Lim', I: 'Sam Lee' });
    assert.equal(owners.R, 'Lina Cruz');
    assert.throws(() => applyRaci({ C: 'Ana Lim' }, team, parse(), { R: true }));
});
test('rejects malformed, ambiguous, unknown and stale suggestions', () => {
    assert.throws(() => parseRaci('bad', team, [title]));
    assert.throws(() => parse(suggestions, team, 'Old task'));
    assert.throws(() => parse(suggestions, [{ ...team[0], role: 'Other' }, team[1]]));
    for (const item of [{ code: 'XX' }, { role: 'A' }, { role: 'X' }, { reason: '' }, { code: 'LC', role: 'C' }]) {
        assert.throws(() => parse([{ ...suggestions[0], ...item }, suggestions[1]]));
    }
});

const row = (owners, periods = [1,2,3]) => ({ title, owners, periods, status: 'accepted', valid: true });
const coverage = (rows, limit = 1) => raciCoverage(rows, 'Lina Cruz', ['Ana Lim'], limit);
test('blank owners are visible defaults and optional roles do not affect coverage', () => {
    const report = coverage([row({}),row({R:'Ana Lim'}),row({A:'Lina Cruz',R:'lina cruz'})]);
    assert.equal(report.defaults,2);
    assert.deepEqual(report.tasks.map(t=>t.missing),[['R','A'],['A'],[]]);
    assert.equal(report.conflicts,0);
    assert.deepEqual(report.people[0].counts,{R:2,A:3,C:0,I:0});
});
test('counts concurrent work only for R, grouping consecutive months with identical tasks',()=>{
    const rows=[row({}),row({A:'Ana Lim'},[2,3,4]),row({R:'Ana Lim',C:'Sam Lee'}),{...row({}),status:'rejected'}];
    const result=coverage(rows);
    assert.deepEqual(result.people[0].windows,[{start:2,end:3,indices:[0,1],available:true}]);
    assert.equal(result.overlaps,1);
    assert.equal(coverage(rows,2).overlaps,0);
    assert.equal(result.people[2].peak,0);
    assert.equal(result.tasks.length,3);
});
test('live conflicts include implicit owners, invalid dates do not inflate peak',()=>{
    const result=coverage([{...row({C:' lina cruz ', I:'Ana Lim'}),valid:false},row({C:'Ana Lim',I:'ANA LIM'})]);
    assert.equal(result.conflicts,2);
    assert.equal(result.people[0].peak,1);
    assert.deepEqual(result.tasks[0].conflicts,['Lina Cruz · R/A/C']);
    assert.equal(coverage([]).tasks.length,0);
});

test('coverage separates unavailable months from concurrent overload and respects personal limits', () => {
    const capacity = { basis: 'full-time', from: 2, to: 3, limit: 2 };
    const check = () => raciCoverage([row({}),row({})], 'Lina Cruz', [], 1, [{name:'Lina Cruz',capacity}]).people[0];
    assert.deepEqual(check().windows, [{start:1,end:1,indices:[0,1],available:false}]);
    capacity.limit=1;
    assert.deepEqual(check().windows[1], {start:2,end:3,indices:[0,1],available:true});
    capacity.from=1;
    capacity.limit=2;
    assert.equal(check().windows.length,0);
});

test('hours are spread across inclusive periods and overloaded months are flagged independently of R count',()=>{
    const profile={name:'Lina Cruz',capacity:{limit:2,from:1,to:6,monthly_hours:160}};
    const tasks=[{...row({}),estimated_hours:210},{...row({},[3,4,5,6]),estimated_hours:440}];
    const report=raciCoverage(tasks,'Lina Cruz',[],2,[profile]);
    const person=report.people[0];
    assert.deepEqual(person.effort.map(e=>e.hours),[70,70,180,110,110,110]);
    assert.deepEqual(person.windows,[{start:3,end:3,indices:[0,1],available:true}]);
    assert.equal(person.peak,2);
    assert.equal(report.overlaps,1);
    tasks[0].owners={R:'Sam Lee'};
    const reassigned=raciCoverage([...tasks,row({R:'Sam Lee'})],'Lina Cruz',['Sam Lee'],2,[profile]);
    assert.equal(reassigned.people[0].effort[0].hours,110);
    assert.equal(reassigned.people[1].effort[0].missing,1);
    assert.equal(reassigned.people[1].effort[0].budget,undefined);
});
