<?php

use App\Services\PlanningService;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;

function assessHousing(string $yaml): TestResponse
{
    return test()->call('POST', route('planning.assess'), [], [], [], ['CONTENT_TYPE' => 'application/yaml'], $yaml);
}

function housingFixture(string $name = 'goal'): string
{
    return file_get_contents(public_path("agents/examples/v1/briefs/housing-$name.yaml"));
}

it('gives a browser and an agent the same stateless assessment', function (string $name): void {
    $source = housingFixture($name);
    $assessment = app(PlanningService::class)->assess($source);
    $agent = assessHousing($source)->assertOk()->assertExactJson($assessment)->assertCookieMissing(config('session.cookie'));
    expect($agent->headers->get('Cache-Control'))->toContain('no-store');
    assessHousing(Yaml::dump(['brief' => $assessment['brief']], 8))->assertExactJson($assessment);
    if ($name === 'goal') {
        $agent->assertJsonCount(11, 'missing')->assertJsonPath('brief.outcome.target', 100)->assertJsonPath('brief.duration.value', 18)->assertJsonPath('next_question.key', 'completion')->assertJsonPath('required_pace', null);
    } else {
        $agent->assertJsonPath('missing', ['crews', 'units_per_crew_month', 'funding'])->assertJsonPath('feasibility', null)->assertJsonPath('dependencies', ['approvals'])->assertJsonPath('next_question.key', 'crews')->assertJsonPath('required_pace.value', 5.56);
    }
})->with(['goal', 'partial']);

it('branches on completion and approvals and preserves zero', function (): void {
    $brief = Yaml::parse(housingFixture('partial'))['brief'];
    unset($brief['outcome']['baseline'],$brief['constraints']['approval_plan']);
    assessHousing(Yaml::dump(compact('brief'), 8))->assertJsonPath('next_question.prompt', 'How many units already have a signed handover?');
    $brief['outcome']['baseline'] = 0;
    $brief['constraints']['crews'] = 2;
    $brief['constraints']['units_per_crew_month'] = 2;
    foreach (['pending', 'partial', 'ready'] as $state) {
        $brief['constraints']['approvals'] = $state;
        assessHousing(Yaml::dump(compact('brief'), 8))->assertJsonPath('remaining', 100)->assertJsonPath('next_question.key', $state === 'ready' ? 'recovery' : 'approval_plan');
    }
    $brief['constraints']['funding'] = 'Available';
    assessHousing(Yaml::dump(compact('brief'), 8))->assertJsonPath('next_question.key', 'recovery');
    $brief['recovery'] = 'Review assumptions first';
    assessHousing(Yaml::dump(compact('brief'), 8))->assertJsonPath('next_question', null)->assertJsonPath('missing', []);
});

it('rejects invalid or conflicting briefs', function (string $extra): void {
    assessHousing(trim(housingFixture())."\n  ".$extra)->assertUnprocessable();
})->with(['extra: true', 'outcome: {baseline: -1}', 'outcome: {baseline: "0"}', 'outcome: {target: 99}', 'duration: {value: 12, unit: month}', 'start_date: "2027-02-29"', 'site: [', 'constraints: {site: &a text, capacity: *a}', str_repeat('z', 17000)]);

it('requires the brief media type', function (): void {
    $this->postJson(route('planning.assess'), [])->assertStatus(415);
});

it('keeps capacity projections separate from readiness and approvals', function (int $baseline, int $crews, int $rate, int $gap, ?int $duration): void {
    $brief = Yaml::parse(housingFixture('partial'))['brief'];
    $brief['outcome']['baseline'] = $baseline;
    $brief['constraints']['crews'] = $crews;
    $brief['constraints']['units_per_crew_month'] = $rate;
    $response = assessHousing(Yaml::dump(compact('brief'), 8))->assertOk()
        ->assertJsonPath('dependencies', ['approvals'])->assertJsonPath('readiness', $gap ? 'shortfall' : 'blocked')
        ->assertJsonPath('feasibility.monthly_capacity', $crews * $rate)
        ->assertJsonPath('feasibility.shortfall', $gap)->assertJsonPath('feasibility.projected_total', 100 - $gap)
        ->assertJsonPath('feasibility.months_needed', $duration);
    if ($gap === 28) {
        $response->assertJsonPath('feasibility.crews_needed', 3)->assertJsonCount(3, 'feasibility.actions');
    }
})->with([[0, 2, 2, 28, 25], [20, 2, 2, 8, 20], [0, 3, 2, 0, 17], [0, 2, 0, 100, null], [100, 0, 0, 0, 0]]);

it('requests evidence for unfamiliar domains without guessing feasibility', function (string $goal): void {
    assessHousing(Yaml::dump(['brief' => compact('goal')], 8))->assertOk()->assertJsonPath('readiness', 'research_required')
        ->assertJsonPath('next_question.key', 'completion')->assertJsonPath('feasibility', null)->assertJsonPath('required_pace', null);
})->with(['I want to launch a flying bicycle in 3 years', 'I want to do a seaweed experiment', 'I want to lose 50 pounds in 6 months']);

it('returns a cited research brief for review without claiming feasibility', function (): void {
    $yaml = file_get_contents(public_path('agents/examples/v1/briefs/flying-bicycle.yaml'));
    $brief = Yaml::parse($yaml)['brief'];
    assessHousing($yaml)->assertOk()->assertJsonPath('brief', $brief)->assertJsonPath('readiness', 'review_required')
        ->assertJsonPath('next_question.prompt', $brief['discovery']['questions'][0])->assertJsonPath('feasibility', null);
    $brief['outcome']['completion'] = 'Prototype demonstration';
    assessHousing(Yaml::dump(compact('brief'), 8))->assertJsonPath('next_question.key', 'evidence');
});

it('rejects incomplete or unsafe research', function (string $path, mixed $value): void {
    $document = Yaml::parseFile(public_path('agents/examples/v1/briefs/flying-bicycle.yaml'));
    data_set($document, 'brief.discovery.'.$path, $value);
    assessHousing(Yaml::dump($document, 8))->assertUnprocessable();
})->with([['sources', []], ['questions', []], ['sources.0.url', 'javascript:alert(1)'], ['sources.0.checked', '2027-02-29'], ['reviewer', ''], ['approved', true]]);

it('keeps the launch outcome and moves the investor conversation to evidence', function (): void {
    $document = Yaml::parseFile(public_path('agents/examples/v1/briefs/flying-bicycle-investors.yaml'));
    $brief = $document['brief'];
    assessHousing(Yaml::dump($document, 8))->assertOk()->assertJsonPath('brief', $brief)
        ->assertJsonPath('next_question.key', 'evidence')
        ->assertJsonPath('next_question.prompt', $brief['discovery']['questions'][0])
        ->assertJsonPath('feasibility', null);
    $document['brief']['evidence'] = 'No independent review yet.';
    assessHousing(Yaml::dump($document, 8))->assertJsonPath('next_question.key', 'research');
    $document['brief']['discovery']['focus'] = 'approval';
    assessHousing(Yaml::dump($document, 8))->assertUnprocessable();
});
