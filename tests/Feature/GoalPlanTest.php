<?php

use App\Services\StudioPlanBuilder;
use App\Services\StudioYaml;
use App\Services\WorkPlanRenderer;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;

function previewGoal(array $brief): TestResponse
{
    return test()->call('POST', route('planning.draft'), [], [], [], ['CONTENT_TYPE' => 'application/yaml'], Yaml::dump(compact('brief'), 10));
}

it('turns landing goals into portable, editable one page proposals', function (string $goal, int $duration, string $unit, int $periods, int $size): void {
    $brief = Yaml::parseFile(public_path('agents/examples/v1/briefs/housing-partial.yaml'))['brief'];
    $brief['goal'] = $goal;
    $brief['duration'] = ['value' => $duration, 'unit' => $unit];
    $brief['constraints']['crews'] = 2;
    $brief['constraints']['units_per_crew_month'] = 2;
    if (! str_contains($goal, 'housing')) {
        $brief = ['goal' => $goal, 'duration' => $brief['duration'], 'outcome' => ['completion' => 'Demonstrate the prototype to investors', 'target' => 1, 'baseline' => 0, 'measure' => 'Demos'], 'start_date' => '2027-01-01', 'project_leader' => 'Ana'];
    }
    $response = previewGoal($brief);
    expect($response->status())->toBe(200, $response->status() === 200 ? '' : substr($response->getContent(), 0, 500));
    $response->assertCookieMissing(config('session.cookie'))->assertJsonPath('timeline.periods', $periods)->assertJsonPath('timeline.period_days', $size);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $yaml = $response->json('yaml');
    $root = Yaml::parse($yaml)['oppm'];
    expect($root['header']['wig']['text'])->toBe($goal)->and($root['dashboard'][0]['current'])->toBe(0);
    $plan = app(StudioPlanBuilder::class)->guestPlan(app(StudioYaml::class)->import($yaml));
    expect(preg_match_all('~/Type\s*/Page\b~', app(WorkPlanRenderer::class)->render($plan)))->toBe(1);
    if ($duration === 18) {
        expect($response->json('forecast'))->toContain('28 units', 'Approvals outstanding');
    }
})->with([['I want to build 100 housing units in 18 months', 18, 'month', 18, 31], ['I want to build 100 housing units in 90 days', 90, 'day', 30, 3], ['Demonstrate a flying bicycle in 3 years', 3, 'year', 36, 31]]);

it('asks for real inputs before building a draft', function (): void {
    previewGoal(['goal' => 'Launch a prototype'])->assertUnprocessable()->assertJsonValidationErrors(['start_date', 'outcome.baseline', 'project_leader', 'duration']);
});

it('keeps the stated baseline and suggests work for the goal', function (string $goal, string $task, int $duration, int $stride): void {
    $response = previewGoal([
        'goal' => $goal, 'duration' => ['unit' => 'day', 'value' => $duration],
        'outcome' => ['measure' => 'Accepted', 'baseline' => 20, 'target' => 100, 'completion' => 'Independently verified'],
        'start_date' => '2027-02-01', 'project_leader' => 'Ana',
    ])->assertOk()->assertJsonPath('timeline.period_days', $stride);
    expect(implode(' ', $response->json('tasks')))->toContain($task);
    $plan = Yaml::parse($response->json('yaml'))['oppm'];
    expect($plan['dashboard'][0]['current'])->toBe(20);
})->with([['I want to sell 100 shirts in 30 days', 'buyers', 30, 1], ['Launch the booking web app', 'acceptance tests', 180, 7], ['Complete a feasibility study', 'evidence', 300, 14]]);

it('rejects invalid durations, mismatched counts and non-YAML requests', function (): void {
    $brief = Yaml::parseFile(public_path('agents/examples/v1/briefs/housing-partial.yaml'))['brief'];
    $brief['outcome']['baseline'] = 101;
    previewGoal($brief)->assertUnprocessable()->assertJsonValidationErrors('outcome.target');
    $brief['outcome']['baseline'] = 0;
    $brief['goal'] = 'Build 100 houses in 4 years';
    unset($brief['duration'],$brief['outcome']['measure']);
    previewGoal($brief)->assertUnprocessable()->assertJsonValidationErrors('duration');
    $this->postJson(route('planning.draft'), [])->assertStatus(415);
});
