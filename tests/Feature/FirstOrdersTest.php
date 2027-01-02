<?php

use App\Http\Middleware\RequireStudioPlan;
use App\Services\BoardSnapshot;
use App\Services\StudioPlanBuilder;
use App\Services\StudioYaml;
use App\Services\WorkPlanRenderer;
use Illuminate\Http\UploadedFile;

it('opens each store review in Studio and renders the one-page scorecard', function (int $day, int $complete, int $replies, int $orders, string $followUp): void {
    $draft = app(StudioYaml::class)->import(file_get_contents(resource_path("oppm/first_100_orders_day_{$day}.yaml")));
    $plan = app(StudioPlanBuilder::class)->guestPlan($draft);
    $source = $draft['source'];
    expect($source['header']['date'])->toBe("Day $day of 30")
        ->and($source['timeline']['periods'])->toBe(30)
        ->and($source['risks'][0]['status'])->toBe($followUp)
        ->and(array_column($source['dashboard'], 'current'))->toBe([$day === 1 ? 0 : 8, $replies, $orders])
        ->and(array_column($source['dashboard'], 'target'))->toBe([8, 45, 100]);
    $tasks = collect($plan->initiatives->all());
    expect($tasks->filter(fn ($task) => $task->status() === 'complete'))->toHaveCount($complete);
    foreach ($tasks as $task) {
        $through = min($task->end_month, $day);
        expect($task->completed_months)->toBe($day === 1 || $through < $task->start_month ? [] : range($task->start_month, $through));
    }
    $pdf = app(WorkPlanRenderer::class)->render($plan, true);
    expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1)
        ->and(str_replace("\0", '', pdfPageCommands($pdf)))->toContain("Day $day of 30", "$complete of 16 tasks complete");
})->with([[1, 0, 0, 0, 'pending'], [14, 9, 30, 24, 'immediate'], [21, 11, 45, 49, 'resolved']]);

it('matches the selected landing page, downloads and workspace for every review', function (): void {
    $this->withoutVite();
    $home = $this->get(route('home'))->assertOk();
    $reviews = [$home->inertiaProps('examples')[0], ...$home->inertiaProps('orderReviews')];
    expect(array_column($reviews, 'key'))->toBe(['orders', 'orders-14', 'orders-21']);
    $sheets = array_combine([1, 14, 21], array_column($reviews, 'elements'));
    foreach ([1 => 0, 14 => 24, 21 => 49] as $day => $paid) {
        $review = array_shift($reviews);
        $key = $review['key'];
        expect($review['score'])->toBe("$paid / 100 paid orders");
        $this->get(route('examples.download', [$key, 'yaml']))->assertContent(file_get_contents(resource_path("oppm/first_100_orders_day_$day.yaml")));
        $pdf = $this->get(route('examples.download', [$key, 'pdf']))->assertDownload("oppm-$key.pdf");
        expect(str_replace("\0", '', pdfPageCommands($pdf->getContent())))->toContain("Day $day of 30");
        $this->post(route('studio.startExample', $key), ['replace' => true])->assertRedirect(route('studio'));
        $studio = $this->get(route('studio'));
        expect($studio->inertiaProps('elements'))->toEqual($review['elements']);
        $map = $studio->inertiaProps('executionMap');
        expect(array_keys($map))->toBe([1, 14, 21]);
        foreach ([1 => [0, 0, 14], 14 => [30, 24, 21], 21 => [45, 49, 23]] as $date => [$replies, $orders, $next]) {
            expect($map[$date]['elements'])->toEqual($day === $date ? null : $sheets[$date])
                ->and($map[$date]['reviewDay'])->toBe($next)
                ->and($map[$date]['metrics'][1]['current'])->toBe($replies)
                ->and($map[$date]['metrics'][2]['current'])->toBe($orders);
        }
    }
    $this->get(route('examples.download', ['orders-30', 'yaml']))->assertNotFound();
});

it('starts a personalized copy at day one without the review scenario', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'orders-21'), ['mode' => 'mine', 'project' => 'New store', 'leader' => 'Kim', 'objective' => 'Open for sales', 'budget' => 2500])->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('executionMap'))->toBeNull();
    $source = session('studio.guest.v1.source');
    expect($source['header']['date'])->toBe('Day 1 of 30')
        ->and(array_column($source['dashboard'], 'current'))->toBe([0, 0, 0, 0])
        ->and(json_encode($source))->not->toContain('Ana Reyes', 'Ben', 'Cara', 'Day 23', 'completed_periods');
});

it('counts review days as a single demo and leaves previews untracked', function (): void {
    $this->withoutVite();
    $base = 'https://oppm-studio.3neti.com';
    $this->get($base.'/')->assertOk();
    $this->post($base.'/studio/examples/orders-14')->assertSessionHasNoErrors();
    $this->post($base.'/studio/examples/orders-21', ['replace' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('beta_activity_days', ['count_visit' => 1, 'count_explore' => 1, 'demo_orders' => 1]);
});

it('withdraws the guide after edits and restores it on undo', function (string $key): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', $key))->assertSessionHasNoErrors();
    $this->patch(route('studio.progress'), ['task' => 1, 'kind' => 'day', 'marker' => 1, 'complete' => $key === 'orders'])->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('executionMap'))->toBeNull();
    $this->post(route('studio.undo'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('executionMap'))->toHaveCount(3);
})->with(['orders', 'orders-14', 'orders-21']);

it('can revisit a store review without replacing the working day or clearing redo', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'orders'))->assertSessionHasNoErrors();
    $this->patch(route('studio.progress'), ['task' => 1, 'kind' => 'day', 'marker' => 1, 'complete' => true])->assertSessionHasNoErrors();
    expect($this->get(route('home'))->inertiaProps('canResumeMap'))->toBeFalse();
    $this->post(route('studio.undo'))->assertSessionHasNoErrors();
    expect($this->get(route('home'))->inertiaProps('canResumeMap'))->toBeTrue();
    $before = $this->get(route('studio'));
    $review = $this->get(route('studio', ['mapDay' => 21]))->assertOk();
    expect($review->inertiaProps('revision'))->toBe($before->inertiaProps('revision'))
        ->and($review->inertiaProps('header.day'))->toBe(1)
        ->and($review->inertiaProps('redoLabel'))->not->toBeNull();
    $this->post(route('studio.redo'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('revision'))->not->toBe($before->inertiaProps('revision'));
});

function mappedOrdersYaml(): string
{
    return file_get_contents(resource_path('oppm/first_100_orders_day_14.yaml'))."\n  execution:\n    outcome: Paid orders\n    lead_task: 6\n    checkpoint: {metric: Launch tasks, period: 10, target: 1}\n";
}

it('imports the private execution example without publishing it and retains its mappings', function (): void {
    $this->withoutVite();
    $yaml = mappedOrdersYaml();
    $this->post(route('studio.importYaml'), ['yaml' => $yaml])->assertSessionHasNoErrors();
    $studio = $this->get(route('studio'))->assertOk();
    expect($studio->inertiaProps('execution.checkpoint.period'))->toBe(10)
        ->and($studio->inertiaProps('execution.outcome'))->toBe('Paid orders')
        ->and($studio->inertiaProps('executionMap'))->toBeNull()
        ->and($studio->inertiaProps('tasks'))->toBeGreaterThan(5);
    $export = $this->get(route('studio.exportYaml'))->assertOk()->getContent();
    expect(app(StudioYaml::class)->import($export)['source']['execution'])->toEqual($studio->inertiaProps('execution'));
    $this->get(route('examples.download', ['mapped_orders', 'yaml']))->assertNotFound();
});

it('rejects missing execution evidence and supports unmapped plans', function (): void {
    $this->withoutVite();
    $yaml = mappedOrdersYaml();
    foreach (['lead_task: 23', 'lead_metric: Unknown', 'checkpoint: {}', 'checkpoint: {metric: Launch tasks, period: 31, target: 1}'] as $mapping) {
        $this->post(route('studio.importYaml'), ['yaml' => strstr($yaml, '  execution:', true)."  execution:\n    $mapping\n"])->assertSessionHasErrors('yaml');
    }
    $this->post(route('studio.importYaml'), ['yaml' => strstr($yaml, '  execution:', true)])->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('execution'))->toBeNull();
});

it('edits execution evidence with history and YAML recovery', function (): void {
    $this->withoutVite();
    $this->post(route('studio.importYaml'), ['yaml' => mappedOrdersYaml()])->assertSessionHasNoErrors();
    $original = $this->get(route('studio'))->inertiaProps('execution');
    $execution = ['wig' => 'Win 100 orders by Day 30', 'outcome' => 'Paid orders', 'leads' => ['Launch tasks'], 'lead_task' => 6, 'checkpoints' => [['metric' => 'Launch tasks', 'target' => 1, 'period' => 10], ['metric' => 'Paid orders', 'target' => 3, 'period' => 21]], 'decision' => 'Prioritize sales?'];
    foreach ([['outcome' => 'Unknown'], ['lead_task' => 23], ['leads' => ['Paid orders']], ['checkpoints' => [...$execution['checkpoints'], $execution['checkpoints'][0]]], ['checkpoints' => [['metric' => 'Launch tasks', 'target' => 1, 'period' => 31]]]] as $invalid) {
        $this->patch(route('studio.updateExecution'), ['execution' => $invalid + $execution])->assertSessionHasErrors('yaml');
    }
    $this->patch(route('studio.updateExecution'), compact('execution'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('execution'))->toEqual($execution);
    $this->post(route('studio.undo'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('execution'))->toEqual($original);
    $this->post(route('studio.redo'))->assertSessionHasNoErrors();
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    expect(app(StudioYaml::class)->import($yaml)['execution'])->toEqual($execution);
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('execution'))->toEqual($execution);
});

it('records weekly snapshots and accounts for every prior commitment across recovery', function (): void {
    $this->withoutVite();
    $this->post(route('studio.importYaml'), ['yaml' => mappedOrdersYaml()])->assertSessionHasNoErrors();
    $studio = fn () => $this->get(route('studio'))->assertOk();
    $route = route('studio.recordReview');
    $one = ['revision' => $studio()->inertiaProps('revision'), 'date' => '2026-12-03', 'next' => '2026-12-10', 'results' => [], 'commitments' => [['owner' => 'Alex', 'action' => 'Review replies'], ['owner' => 'Sam', 'action' => 'Review orders']]];
    $this->post($route, $one + ['scoreboard' => [['current' => 999]]])->assertSessionHasNoErrors();
    $first = $studio();
    $snapshot = $first->inertiaProps('weeklyReviews.0');
    expect($snapshot['scoreboard'])->toEqual($first->inertiaProps('dashboard'))
        ->and($snapshot['meeting']['checks'][0]['period'])->toBe(10)
        ->and($snapshot['meeting']['ends'])->toEqual(array_column($first->inertiaProps('rows'), 'end_month'))
        ->and($snapshot['meeting']['complete'])->toBe($first->inertiaProps('currentStats.complete'))
        ->and($snapshot['meeting']['ordersAt14'])->toBeNull();
    $this->post($route, $one)->assertSessionHasErrors('revision');
    $measures = $first->inertiaProps('dashboard');
    $measures[0]['current']++;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $two = ['revision' => $studio()->inertiaProps('revision'), 'date' => '2026-12-10', 'next' => '2026-12-17', 'results' => ['Done', 'Carry forward'], 'commitments' => []];
    $this->post($route, ['results' => ['Done']] + $two)->assertSessionHasErrors('results');
    $this->post($route, ['date' => $one['date']] + $two)->assertSessionHasErrors('date');
    $this->post($route, $two)->assertSessionHasNoErrors();
    $history = $studio()->inertiaProps('weeklyReviews');
    expect($history[0])->toEqual($snapshot)->and($history[1]['scoreboard'][0]['current'])->toBe($measures[0]['current'])->and($history[1]['commitments'])->toEqual([$one['commitments'][1]]);
    $this->post(route('studio.undo'))->assertSessionHasNoErrors();
    expect($studio()->inertiaProps('weeklyReviews'))->toEqual([$snapshot]);
    $this->post(route('studio.redo'))->assertSessionHasNoErrors();
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    expect($studio()->inertiaProps('weeklyReviews'))->toEqual($history);
});

it('records board rulings and reviews open actions independently of weekly reliability', function (): void {
    $this->withoutVite();
    $this->post(route('studio.importYaml'), ['yaml' => mappedOrdersYaml()])->assertSessionHasNoErrors();
    $plan = fn () => $this->get(route('studio'))->assertOk();
    $revision = fn () => $plan()->inertiaProps('revision');
    $route = route('studio.recordDecision');
    $decision = ['decision' => 'Extend support', 'outcome' => 'Approved', 'date' => '2026-12-21', 'owner' => 'Sam', 'action' => 'Confirm coverage', 'due' => '2026-12-28', 'revision' => $revision()];
    foreach (['owner' => '', 'outcome' => 'Maybe', 'due' => '2026-12-20', 'action' => ''] as $key => $value) {
        $this->post($route, [$key => $value] + $decision)->assertSessionHasErrors($key);
    }
    $this->post($route, $decision)->assertSessionHasNoErrors();
    $this->post($route, $decision)->assertSessionHasErrors('revision');
    $this->post($route, ['outcome' => 'Deferred', 'revision' => $revision(), 'owner' => 'Alex'] + $decision)->assertSessionHasNoErrors();
    $this->post($route, ['outcome' => 'Rejected', 'revision' => $revision(), 'date' => '2026-12-30', 'due' => '2027-01-01'] + $decision)->assertSessionHasNoErrors();
    [$a,$b,$c] = array_column($plan()->inertiaProps('boardDecisions'), 'id');
    $weekly = route('studio.recordReview');
    $review = ['revision' => $revision(), 'date' => '2026-12-28', 'next' => '2027-01-04', 'commitments' => [], 'results' => []];
    foreach ([[], [$a => 'Done'], [$a => 'Done', $c => 'Done'], [$a => 'Done', $b => 'Invalid']] as $results) {
        $this->post($weekly, ['decisionResults' => $results] + $review)->assertSessionHasErrors(isset($results[$b]) ? 'decisionResults.'.$b : 'decisionResults');
    }
    $this->post($weekly, ['decisionResults' => [$a => 'Done', $b => 'Carry forward']] + $review)->assertSessionHasNoErrors();
    $query = ['meeting' => '2026-12-28', 'revision' => $revision(), 'download' => 1];
    $archived = ['historical' => 1, 'packet' => 1] + $query;
    $this->get(route('studio.pdf', $archived))->assertOk()->assertDownload('historical-board-packet-2026-12-28.pdf');
    $this->get(route('studio.pdf', ['meeting' => '2026-12-21'] + $archived))->assertNotFound();
    $snapshot = session(RequireStudioPlan::DRAFT.'.weeklyReviews.0.boardSnapshot');
    [$frozen,$decisions] = BoardSnapshot::restore($snapshot);
    expect($decisions)->toHaveCount(2)
        ->and($plan()->inertiaProps('weeklyReviews.0'))->not->toHaveKey('boardSnapshot')
        ->and($plan()->inertiaProps('weeklyReviews.0.snapshotOrigin'))->toBe('Captured');
    foreach ([0 => 'summary', 1 => 'packet'] as $packet => $name) {
        $result = $this->get(route('studio.pdf', ['packet' => $packet] + $query))->assertOk()->assertDownload('board-'.$name.'-2026-12-28.pdf');
        expect($result->getContent())->toStartWith('%PDF-');
    }
    $this->get(route('studio.pdf', ['meeting' => '2026-12-29'] + $query))->assertNotFound();
    $this->get(route('studio.pdf', ['revision' => str_repeat('0', 64)] + $query))->assertStatus(409);
    $this->get(route('studio.pdf', ['meeting' => '2026-12-28']))->assertSessionHasErrors('revision');

    expect($plan()->inertiaProps('boardDecisions.0.closedOn'))->toBe('2026-12-28')
        ->and($plan()->inertiaProps('weeklyReviews.0.results'))->toBe([]);
    $this->post(route('studio.undo'))->assertSessionHasNoErrors();
    expect($plan()->inertiaProps('boardDecisions.0.closedOn'))->toBeNull();
    $this->post(route('studio.redo'))->assertSessionHasNoErrors();
    $this->patch(route('studio.updateHeader'), ['project' => 'January board'] + $plan()->inertiaProps('header'))->assertSessionHasNoErrors();
    $this->post($weekly, ['revision' => $revision(), 'date' => '2027-01-04', 'next' => '2027-01-11', 'decisionResults' => [$b => 'Done', $c => 'Done']] + $review)->assertSessionHasNoErrors();
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    expect(session(RequireStudioPlan::DRAFT.'.weeklyReviews.0.boardSnapshot'))->toBe($snapshot);
    $this->patch(route('studio.updateHeader'), ['project' => 'Renamed after review'] + $plan()->inertiaProps('header'))->assertSessionHasNoErrors();
    $compare = ['earlier' => '2026-12-28', 'later' => '2027-01-04', 'revision' => $revision()];
    $this->getJson(route('studio.compareMeetings', $compare))->assertOk()
        ->assertJsonPath('details.0.current', 'January board')->assertJsonPath('sheetChanged', true)->assertJsonCount(2, 'actions')
        ->assertJsonPath('actions.0.change', 'Completed')->assertJsonPath('actions.0.owner', 'Alex')
        ->assertJsonPath('actions.1.change', 'New decision')->assertJsonPath('actions.1.after', 'Completed')
        ->assertJsonMissingPath('boardSnapshot');
    $this->getJson(route('studio.compareMeetings', ['earlier' => '2026-12-21'] + $compare))->assertNotFound();
    $this->getJson(route('studio.compareMeetings', ['later' => '2026-12-28'] + $compare))->assertNotFound();
    $this->getJson(route('studio.compareMeetings', ['revision' => 'stale'] + $compare))->assertStatus(409);
    $book = ['book_from' => '2026-12-28', 'book_to' => '2027-01-04', 'revision' => $revision()];
    $file = $this->get(route('studio.pdf', $book))->assertOk()->assertDownload('board-book-2026-12-28-to-2027-01-04.pdf');
    expect(str_replace("\0", '', pdfPageCommands($file->getContent())))->toContain('Board reporting', 'January board', 'CONFIDENTIAL', 'PAGE 01 / 07')->not->toContain('Renamed after review');
    $branding = ['organization' => 'Sample organization', 'reference' => 'TEST-BOOK-01', 'classification' => 'Restricted', 'color' => '#2251FF'] + $book;
    $profile = array_diff_key($branding, ['book_from' => 1, 'book_to' => 1]);
    foreach ([[], ['size' => 'A3', 'appearance' => 'monochrome'], ['meeting' => '2026-12-28', 'packet' => 1, 'historical' => 1], ['meeting' => '2026-12-28', 'packet' => 1]] as $options) {
        $brandedSheet = $this->post(route('studio.brandedPdf'), $options + $profile)->assertOk();
        expect(str_replace("\0", '', pdfPageCommands($brandedSheet->getContent())))->toContain('Sample organization', 'TEST-BOOK-01', 'RESTRICTED', 'Rev. 01');
    }
    $this->post(route('studio.brandedPdf'), ['revision' => str_repeat('0', 64)] + $profile)->assertStatus(409);
    $this->post(route('studio.brandedPdf'), ['color' => 'bad'] + $profile)->assertSessionHasErrors('color');
    $this->travel(2)->minutes();
    $source = ['author' => 'Board clerk', 'saved' => '2026-12-28 01:00', 'classification' => 'Confidential', 'note' => 'Initial issue'];
    $report = ['project' => 'Library', 'kind' => 'Board book', 'from' => 1, 'to' => 2, 'narrative' => 'Two tasks completed.',
        'sources' => [$source, ['note' => 'Final issue'] + $source],
        'changes' => [['label' => 'Progress', 'before' => 'One', 'after' => 'Three']]];
    $reportUrl = route('studio.brandedPdf');
    $comparison = $this->post($reportUrl, ['comparison' => json_encode($report), 'classification' => 'Public'] + $profile)->assertOk()->assertDownload('test-book-01-comparison-rev-01-to-02.pdf');
    expect(str_replace("\0", '', pdfPageCommands($comparison->getContent())))->toContain('Revision comparison', 'CONFIDENTIAL', 'Rev. 01', 'Rev. 02', 'Initial issue', 'Final issue', 'Two tasks completed.', 'Progress', 'Three');
    $this->post($reportUrl, ['comparison' => json_encode(['to' => 1] + $report)] + $profile)->assertSessionHasErrors('comparison.to');
    $this->post($reportUrl, ['comparison' => 'invalid'] + $profile)->assertSessionHasErrors('comparison');
    $dossier = $this->post($reportUrl, ['comparison' => json_encode(['pages' => [7, 7]] + $report)] + $profile)->assertOk();
    expect(str_replace("\0", '', pdfPageCommands($dossier->getContent())))->toContain('Revision dossier', '17 pages', 'Rev. 01 to Rev. 02');
    expect(str_replace("\0", '', pdfPageCommands($dossier->getContent(), 2)))->toContain('Table of contents', 'Pages 04 - 10', 'Pages 11 - 17');
    expect(str_replace("\0", '', pdfPageCommands($dossier->getContent(), 3)))->toContain('Executive update', 'Two tasks completed.');
    $this->post($reportUrl, ['comparison' => json_encode(['pages' => [0, 251]] + $report)] + $profile)->assertSessionHasErrors(['comparison.pages.0', 'comparison.pages.1']);
    $long = array_fill(0, 45, $report['changes'][0]);
    $long[44]['label'] = 'Last change';
    $many = $this->post($reportUrl, ['comparison' => json_encode(['changes' => $long] + $report)] + $profile)->assertOk();
    expect(str_replace("\0", '', pdfPageCommands($many->getContent(), 3)))->toContain('Last change', '03 / 03', 'TRACKED FIELD');
    $this->travel(2)->minutes();
    $custom = route('studio.brandedBook');
    foreach ([$custom => $branding, route('studio.brandedPdf') => $profile, route('studio.brandedPdf').'?packet=1' => ['meeting' => '2026-12-28', 'packet' => 1, 'historical' => 1] + $profile] as $url => $data) {
        $archive = $this->post($url, ['archive_facts' => 1] + $data)->assertOk()->assertJsonStructure(['facts' => [['tasks', 'metrics', 'risks', 'actions', 'date']], 'pdf', 'filename']);
        expect(base64_decode($archive->json('pdf')))->toStartWith('%PDF');
        expect($archive->json('facts'))->toHaveCount(isset($data['book_from']) ? 2 : 1);
        expect($archive->json('facts.0.tasks'))->not->toBeEmpty();
        $second = $this->post($url, ['document_revision' => 2] + $data)->assertOk();
        expect(str_replace("\0", '', pdfPageCommands($second->getContent())))->toContain('TEST-BOOK-01', 'Rev. 02')->not->toContain('Rev. 01');
        expect($second->headers->get('Content-Disposition'))->toContain('-rev-02.pdf');
    }
    foreach ([0, 100, 'wrong'] as $invalid) {
        $this->post($custom, ['document_revision' => $invalid] + $branding)->assertSessionHasErrors('document_revision');
    }
    $branded = $this->post($custom, $branding)->assertOk();
    expect(str_replace("\0", '', pdfPageCommands($branded->getContent())))->toContain('Sample organization', 'TEST-BOOK-01', 'RESTRICTED')->not->toContain('CONFIDENTIAL');
    $this->post($custom, ['logo' => UploadedFile::fake()->create('invalid.svg', 1, 'image/svg+xml'), 'classification' => 'Invalid', 'color' => 'red'] + $branding)->assertSessionHasErrors(['logo', 'classification', 'color']);
    $this->get(route('studio.pdf', $book))->assertOk();
    $this->get(route('studio.pdf', ['revision' => str_repeat('0', 64)] + $book))->assertStatus(409);
    $this->get(route('studio.pdf', ['book_from' => '2026-12-21'] + $book))->assertNotFound();
    $this->get(route('studio.pdf', ['book_to' => '2026-12-28'] + $book))->assertSessionHasErrors('book_to');
    $this->get(route('studio.pdf', array_diff_key($book, ['revision' => 1])))->assertSessionHasErrors('revision');
    $entry = ['date' => '2026-12-28', 'revision' => $revision()];
    $this->getJson(route('studio.archiveMeeting', $entry))->assertOk()->assertJsonPath('project', $frozen->project())
        ->assertJsonPath('narrative.heading', 'First recorded review')->assertJsonCount(2, 'items')
        ->assertJsonPath('items.0.closedOn', '2026-12-28')->assertJsonPath('items.1.closedOn', null)->assertJsonMissingPath('boardSnapshot');
    $this->getJson(route('studio.archiveMeeting', ['revision' => 'stale'] + $entry))->assertStatus(409);
    $this->getJson(route('studio.archiveMeeting', ['date' => '2026-12-21'] + $entry))->assertNotFound();
    $packet = $this->get(route('studio.pdf', ['revision' => $revision()] + $archived))->assertOk()->getContent();
    expect(str_replace("\0", '', pdfPageCommands($packet)))->toContain($frozen->project())->not->toContain('Renamed after review');
    expect(str_replace("\0", '', pdfPageCommands($this->get(route('studio.pdf'))->getContent())))->toContain('Renamed after review');
    expect($plan()->inertiaProps('boardDecisions.1.closedOn'))->toBe('2027-01-04')
        ->and($plan()->inertiaProps('weeklyReviews.0.decisionResults')[$b])->toBe('Carry forward');
});

it('preserves store benchmarks and carryovers across consecutive meeting summaries', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'orders-14'))->assertRedirect(route('studio'));
    $commitment = ['owner' => 'Ben', 'action' => 'Report replies'];
    foreach ([['2027-01-02', '2027-01-09'], ['2027-01-09', '2027-01-16']] as $index => [$date, $next]) {
        $this->post(route('studio.recordReview'), [
            'date' => $date, 'next' => $next,
            'revision' => $this->get(route('studio'))->inertiaProps('revision'),
            'commitments' => $index === 0 ? [$commitment] : [],
            'results' => $index === 0 ? [] : ['Carry forward'],
        ])->assertSessionHasNoErrors();
    }
    $reviews = $this->get(route('studio'))->inertiaProps('weeklyReviews');
    expect(array_column(array_column($reviews, 'meeting'), 'ordersAt14'))->toBe([24, 24])
        ->and($reviews[1]['commitments'])->toEqual([$commitment]);
});

it('renders a branded weekly summary only for a saved review and paginates long reports', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'orders-14'))->assertRedirect(route('studio'));
    $this->post(route('studio.recordReview'), [
        'date' => '2027-01-02', 'next' => '2027-01-09',
        'revision' => $this->get(route('studio'))->inertiaProps('revision'),
        'commitments' => [['owner' => 'Ben', 'action' => 'Review replies']], 'results' => [],
    ])->assertSessionHasNoErrors();
    $data = [
        'revision' => $this->get(route('studio'))->inertiaProps('revision'),
        'weekly' => '2027-01-02', 'organization' => 'Example Team', 'reference' => 'TEAM-WKS-20270102',
        'classification' => 'Internal', 'color' => '#123456',
        'sections' => array_fill(0, 6, ['title' => 'Commitments', 'lines' => ['Ben will review replies']]),
    ];
    $url = route('studio.brandedPdf');
    $pdf = $this->post($url, $data)->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
    expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1)
        ->and(str_replace("\0", '', pdfPageCommands($pdf)))->toContain('TEAM-WKS-20270102', 'Ben will review replies', '2027-01-09');
    $this->post($url, ['weekly' => '2027-01-03'] + $data)->assertNotFound();
    $this->post($url, ['sections' => []] + $data)->assertSessionHasErrors('sections');
    $packet = ['weekly_packet' => '1', 'reference' => 'TEAM-WRP-20270102'] + $data;
    $combined = $this->post($url, $packet)->assertOk()->getContent();
    expect(preg_match_all('~/Type\s*/Page\b~', $combined))->toBe(2)
        ->and(str_replace("\0", '', pdfPageCommands($combined)))->toContain('Day 14 of 30', 'TEAM-WRP-20270102')->not->toContain('Ben will review replies')
        ->and(str_replace("\0", '', pdfPageCommands($combined, 2)))->toContain('Captured OPPM on page 1', 'Ben will review replies', 'TEAM-WRP-20270102');
    $measures = $this->get(route('studio'))->inertiaProps('dashboard');
    $measures[2]['current'] = 35;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $this->post($url, $packet)->assertStatus(409);
    $packet['revision'] = $this->get(route('studio'))->inertiaProps('revision');
    $updated = $this->post($url, $packet)->assertOk()->getContent();
    expect(pdfPageCommands($updated))->toBe(pdfPageCommands($combined));
    $data = $packet;
    $data['sections'][2]['lines'] = array_fill(0, 45, str_repeat('Long action ', 15));
    $data['sections'][2]['lines'][] = 'Final action';
    $long = $this->post($url, $data)->assertOk()->getContent();
    $pages = preg_match_all('~/Type\s*/Page\b~', $long);
    expect($pages)->toBeGreaterThan(2)
        ->and(str_replace("\0", '', pdfPageCommands($long, $pages)))->toContain('Final action', 'TEAM-WRP-20270102');
    session()->forget(RequireStudioPlan::DRAFT.'.weeklyReviews.0.boardSnapshot');
    $packet['revision'] = $this->get(route('studio'))->inertiaProps('revision');
    $this->post($url, $packet)->assertNotFound();
});

it('prints all four disciplines on the selected A3 snapshot without changing the active review', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'orders-14'))->assertRedirect(route('studio'));
    $revision = $this->get(route('studio'))->inertiaProps('revision');
    $options = ['revision' => $revision, 'execution_map' => 1];
    foreach ([1, 14, 21] as $day) {
        $pdf = $this->get(route('studio.pdf', $options + ['map_day' => $day]))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1)
            ->and(str_replace("\0", '', pdfPageCommands($pdf)))->toContain("Day $day of 30", 'Wildly important goal', 'Lead measures', 'Scoreboard', 'Accountability');
    }
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($revision);
    $this->get(route('studio.pdf', $options + ['map_day' => 9]))->assertSessionHasErrors('map_day');
    $this->post(route('studio.importYaml'), ['yaml' => mappedOrdersYaml()])->assertSessionHasNoErrors();
    $this->get(route('studio.pdf', $options))->assertStatus(409);
    $options['revision'] = $this->get(route('studio'))->inertiaProps('revision');
    $this->get(route('studio.pdf', $options + ['map_day' => 14]))->assertUnprocessable();
    $this->get(route('studio.pdf', $options + ['download' => 1]))->assertOk();
});

it('separates board sheets and private presenter cues in the same A3 review bundle', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'orders-14'))->assertRedirect(route('studio'));
    $revision = $this->get(route('studio'))->inertiaProps('revision');
    $options = ['execution_map' => 1, 'revision' => $revision, 'map_day' => 21];
    $this->get(route('studio.pdf', $options + ['copy' => 'unknown']))->assertSessionHasErrors('copy');
    $bundle = $this->get(route('studio.pdf', $options + ['copy' => 'pair']))->assertOk()->assertHeader('Content-Type', 'application/zip');
    $path = tempnam(sys_get_temp_dir(), 'copies');
    try {
        file_put_contents($path, $bundle->getContent());
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue()->and($zip->numFiles)->toBe(2);
        foreach (['board', 'presenter'] as $i => $copy) {
            $file = $zip->getFromIndex($i);
            $single = $this->get(route('studio.pdf', $options + ['copy' => $copy]))->assertOk()->getContent();
            $text = str_replace("\0", '', pdfPageCommands($file));
            expect($zip->getNameIndex($i))->toContain($copy)
                ->and(preg_match_all('~/Type\s*/Page\b~', $file))->toBe(1)
                ->and($text)->toContain('Day 21 of 30')->toEqual(str_replace("\0", '', pdfPageCommands($single)));
            if ($copy === 'board') {
                expect($text)->not->toContain('PRIVATE SPEAKING CUE', 'Ask Ana and Cara', 'Wildly important goal');
            } else {
                expect($text)->toContain('PRIVATE SPEAKING CUE', 'Ask Ana and Cara', 'Wildly important goal');
            }
        }
        $zip->close();
    } finally {
        unlink($path);
    }
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($revision);
});
