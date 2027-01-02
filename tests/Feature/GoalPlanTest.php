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

it('maps referenced research into a reviewable 36-month one-page OPPM', function (): void {
    $brief = Yaml::parseFile(public_path('agents/examples/v1/briefs/flying-bicycle-investors.yaml'))['brief'];
    $brief['outcome'] += ['measure' => 'Demos', 'baseline' => 0, 'target' => 1];
    $brief += ['start_date' => '2027-01-01', 'project_leader' => 'Lina Cruz'];
    $response = previewGoal($brief)->assertOk()->assertSee('Research sources')->assertJsonCount(7, 'research_tasks')->assertJsonPath('timeline.periods', 36);
    $yaml = $response->json('yaml');
    $root = Yaml::parse($yaml)['oppm'];
    foreach ($brief['discovery']['tasks'] as $i => $task) {
        $row = $root['initiatives'][$i];
        expect($row['title'])->toBe($task['title'])->and($row['start'])->toBe($task['start_month'])->and($row['end'])->toBe($task['end_month'])
            ->and($row['tor_references'][0])->toStartWith('S'.$task['source'].' · ')
            ->and($row['key_results'])->toBe([$task['objective'] === 'readiness' ? 'G1' : 'G2']);
    }
    $plan = app(StudioPlanBuilder::class)->guestPlan(app(StudioYaml::class)->import($yaml));
    expect(preg_match_all('~/Type\s*/Page\b~', app(WorkPlanRenderer::class)->render($plan)))->toBe(1);
    foreach (['discovery.tasks.0.source' => 3, 'discovery.tasks.1.end_month' => 2, 'discovery.tasks.2.completed' => true, 'duration.value' => 2, 'start_date' => '2027-01-15'] as $field => $value) {
        $bad = $brief;
        data_set($bad, $field, $value);
        previewGoal($bad)->assertUnprocessable();
    }
});

it('renders only retained research tasks with revised dates and source references', function (): void {
    $brief = Yaml::parseFile(public_path('agents/examples/v1/briefs/flying-bicycle-investors.yaml'))['brief'];
    $brief['outcome'] += ['measure' => 'Demos', 'baseline' => 0, 'target' => 1];
    $brief += ['start_date' => '2027-01-01', 'project_leader' => 'Lina Cruz'];
    $tasks = $brief['discovery']['tasks'];
    $tasks[2]['title'] = 'Ask an independent aviation specialist to review prototype feasibility';
    $tasks[2]['start_month'] = 4;
    $tasks[2]['end_month'] = 10;
    unset($tasks[1]);
    $brief['discovery']['tasks'] = array_values($tasks);
    $response = previewGoal($brief)->assertOk()->assertJsonCount(6, 'research_tasks');
    $yaml = $response->json('yaml');
    $rows = Yaml::parse($yaml)['oppm']['initiatives'];
    expect($rows)->toHaveCount(6)->and($yaml)->not->toContain('Compare the bicycle concept')
        ->and($rows[1]['title'])->toBe($tasks[2]['title'])->and($rows[1]['start'])->toBe(4)->and($rows[1]['end'])->toBe(10)
        ->and($rows[1]['tor_references'][0])->toStartWith('S1 · ');
    $plan = app(StudioPlanBuilder::class)->guestPlan(app(StudioYaml::class)->import($yaml));
    expect(preg_match_all('~/Type\s*/Page\b~', app(WorkPlanRenderer::class)->render($plan)))->toBe(1);
});

it('retains individual research owners and rejects conflicting assignments', function (): void {
    $brief = Yaml::parseFile(public_path('agents/examples/v1/briefs/flying-bicycle-investors.yaml'))['brief'];
    $brief['start_date'] = '2027-01-01';
    $brief['outcome'] += ['measure' => 'Demos', 'baseline' => 0, 'target' => 1];
    $brief['project_leader'] = 'Lina Cruz';
    $brief['discovery']['tasks'][2]['owners'] = ['R' => 'Marco Reyes', 'A' => 'Lina Cruz', 'C' => 'Ana Lim', 'I' => 'Sam Lee'];
    $plan = Yaml::parse(previewGoal($brief)->assertOk()->json('yaml'))['oppm'];
    expect(array_column($plan['stakeholders'], 'name'))->toBe(['Lina Cruz', 'Marco Reyes', 'Ana Lim', 'Sam Lee'])
        ->and($plan['initiatives'][2]['raci'])->toBe(['PL' => 'A', 'P1' => 'R', 'P2' => 'C', 'P3' => 'I'])
        ->and($plan['initiatives'][0]['raci'])->toBe(['PL' => 'A/R']);
    $brief['discovery']['tasks'][2]['owners']['I'] = 'ana lim';
    previewGoal($brief)->assertStatus(422);
});

it('keeps the defined team including unassigned members through Studio YAML', function (): void {
    $brief = Yaml::parseFile(public_path('agents/examples/v1/briefs/flying-bicycle-investors.yaml'))['brief'];
    $brief += ['start_date' => '2027-01-01', 'project_leader' => 'Lina Cruz'];
    $brief['outcome'] += ['measure' => 'Demos', 'baseline' => 0, 'target' => 1];
    $brief['discovery']['team'] = [
        ['name' => 'Lina Cruz', 'code' => 'LC', 'role' => 'Project Leader'],
        ['name' => 'Ana Lim', 'code' => 'AL', 'role' => 'Test Lead', 'capacity' => ['basis' => 'part-time', 'monthly_hours' => 80, 'limit' => 1, 'from' => 3, 'to' => 24]],
        ['name' => 'Sam Lee', 'code' => 'SL', 'role' => 'Sponsor'],
    ];
    $brief['discovery']['tasks'][2]['estimated_hours'] = 360;
    $brief['discovery']['tasks'][2]['owners'] = ['R' => 'Ana Lim'];
    $yaml = previewGoal($brief)->assertOk()->json('yaml');
    $studio = app(StudioYaml::class);
    $plan = app(StudioPlanBuilder::class)->guestPlan($studio->import($yaml));
    $root = Yaml::parse($studio->export($plan, []))['oppm'];
    expect($root['stakeholders'])->toEqual($brief['discovery']['team'])
        ->and($root['initiatives'][2]['estimated_hours'])->toBe(360)
        ->and($root['initiatives'][2]['raci'])->toEqual(['LC' => 'A', 'AL' => 'R'])
        ->and($root['risks'][0]['raci'])->toEqual(['LC' => 'A/R']);
    $brief['discovery']['team'][1]['capacity']['to'] = 2;
    previewGoal($brief)->assertStatus(422);
    $brief['discovery']['team'][1]['capacity']['to'] = 24;
    $brief['discovery']['team'][1]['code'] = 'LC';
    previewGoal($brief)->assertStatus(422);
});
