<?php

use App\Data\TimelineData;
use App\Services\StudioPlanBuilder;
use App\Services\StudioYaml;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;

it('imports, prints and restores an independent reference plan', function (string $name, int $periods, ?string $end): void {
    $this->withoutVite();
    config(['studio.test_fixture' => null]);
    $yaml = file_get_contents(public_path("agents/examples/v1/$name.yaml"));
    $source = Yaml::parse($yaml)['oppm'];
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $page = $this->get(route('studio'))->assertOk();
    expect($page->inertiaProps('days'))->toBe($periods)
        ->and($page->inertiaProps('execution'))->toEqual($source['execution'])
        ->and($page->inertiaProps('project'))->toBe($source['header']['project'])
        ->and($page->inertiaProps('dashboard.0.current'))->toBe($source['dashboard'][0]['current']);
    $pdf = $this->get(route('studio.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1);
    $export = $this->get(route('studio.exportYaml'))->assertDownload('studio-plan.yaml')->getContent();
    $this->post(route('studio.importYaml'), ['yaml' => $export])->assertSessionHasNoErrors();
    $restored = $this->get(route('studio'))->assertOk();
    expect($restored->inertiaProps('elements'))->toEqual($page->inertiaProps('elements'))
        ->and($restored->inertiaProps('execution'))->toEqual($source['execution']);
    $plan = app(StudioPlanBuilder::class)->guestPlan(app(StudioYaml::class)->import($export));
    if ($end !== null) {
        expect($plan->timeline->dateFor($periods, true)->toDateString())->toBe($end);
    }
    if ($plan->timeline->period_days === TimelineData::MONTHLY) {
        $labels = array_column($restored->inertiaProps('elements'), 'text');
        foreach (range(1, $periods) as $index) {
            expect($labels)->toContain($plan->timeline->periodLabel($index, true));
        }
    }
    if ($periods === 18) {
        expect($plan->timeline->dateFor(14, true)->toDateString())->toBe('2028-02-29');
    }
})->with([
    ['shirts', 30, null],
    ['housing', 30, '2027-03-31'],
    ['web-app', 6, '2027-06-30'],
    ['shirts-12-months', 12, '2027-12-31'],
    ['housing-18-months', 18, '2028-06-30'],
]);

it('rejects inconsistent dates and undeclared references even when the structure is valid', function (string $field, mixed $value): void {
    $doc = Yaml::parseFile(public_path('agents/examples/v1/shirts.yaml'));
    data_set($doc, 'oppm.'.$field, $value);
    app(StudioYaml::class)->import(Yaml::dump($doc, 10));
})->with([
    ['header.date', 'Day 1 of 29'],
    ['initiatives.0.key_results.0', 'G3'],
    ['execution.checkpoints.0.metric', 'Missing'],
    ['risks.0.review_day', 31],
])->throws(ValidationException::class);
