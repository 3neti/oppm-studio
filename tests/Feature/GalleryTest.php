<?php

use Illuminate\Support\Facades\Crypt;

it('shows only fictional examples and opens the exact preview without signing in', function (): void {
    $this->withoutVite();
    $home = $this->get(route('home'))->assertOk()->assertDontSee('FASTrAC')->assertDontSee('Lester Hurtado');
    $examples = $home->inertiaProps('examples');
    expect(array_column($examples, 'key'))->toBe(['orders', 'website', 'event', 'product', 'wedding', 'library', 'rad', 'cicd', 'pagibig']);
    foreach ($examples as $example) {
        $key = $example['key'];
        $this->get(route('examples.download', [$key, 'yaml']))->assertDownload("oppm-$key.yaml")->assertSeeText($example['title']);
        $pdf = $this->get(route('examples.download', [$key, 'pdf']))->assertDownload("oppm-$key.pdf");
        expect($pdf->getContent())->toStartWith('%PDF-');
        $this->post(route('studio.startExample', $key), ['replace' => true])->assertRedirect(route('studio'));
        $plan = $this->get(route('studio'))->assertOk();
        expect($plan->inertiaProps('elements'))->toEqual($example['elements']);
        expect($plan->inertiaProps('independent'))->toBeTrue();
    }
});

it('protects existing edits and resets guest copies to the selected example', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'website'))->assertRedirect(route('studio'));
    $this->patch(route('studio.progress'), ['task' => 5, 'kind' => 'day', 'marker' => 7, 'complete' => true])->assertSessionHasNoErrors();
    $revision = $this->get(route('studio'))->inertiaProps('revision');
    $this->get(route('home'))->assertOk();
    $this->get(route('examples.download', ['library', 'pdf']))->assertOk();
    $this->post(route('studio.startExample', 'event'))->assertSessionHasErrors('example');
    $this->post(route('studio.startExample', 'fastrac'))->assertNotFound();
    $this->get(route('examples.download', ['fastrac', 'yaml']))->assertNotFound();
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($revision);
    $this->delete(route('studio.reset'))->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('project'))->toBe('Website Redesign');
});

it('serves production guests without consulting legacy private sessions', function (): void {
    $this->withoutVite();
    app()->instance('env', 'production');
    config(['studio.test_fixture' => resource_path('oppm/fastrac_task_7_partial_progress.yaml')]);
    $this->withSession(['studio.task7.day3' => ['source' => ['private' => 'Lester Hurtado']], 'studio.example' => 'fastrac', 'studio.task7.day3_undo' => [['label' => 'private']]]);
    expect($this->get(route('home'))->assertOk()->inertiaProps('hasWork'))->toBeFalse();
    $this->get(route('studio'))->assertRedirect(route('home'))->assertSessionHas('missingPlan');
    $this->get(route('studio.pdf'))->assertGone();
    $this->get(route('studio.exportYaml'))->assertGone();
    $this->post(route('studio.startExample', 'product'), ['_token' => csrf_token()])->assertRedirect(route('studio'));
    $page = $this->get(route('studio'))->assertOk()->assertDontSee('Lester Hurtado')->assertDontSee('FASTrAC');
    expect($page->inertiaProps('project'))->toBe('Product Launch')->and($page->inertiaProps('undoLabel'))->toBeNull();
    $this->get(route('studio.exportYaml'))->assertDownload('studio-plan.yaml')->assertSeeText('guest-v1')->assertDontSee('task7');
    $this->get(route('studio.pdf'))->assertOk();
    $this->delete(route('studio.reset'), ['_token' => csrf_token()])->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('project'))->toBe('Product Launch');
    $this->patch(route('studio.progress'), [], ['X-Inertia' => 'true'])->assertRedirect(route('home'));
});

it('rejects private exports and encrypted copies even with a shared application key', function (): void {
    $this->withoutVite();
    config(['studio.test_fixture' => resource_path('oppm/fastrac_task_7_partial_progress.yaml')]);
    $this->patch(route('studio.progress'), ['task' => 12, 'kind' => 'day', 'marker' => 5, 'complete' => true])->assertSessionHasNoErrors();
    $snapshot = $this->get(route('studio'))->inertiaProps('snapshot');
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    config(['studio.test_fixture' => null]);
    $this->flushSession();
    $this->post(route('studio.startExample', 'library'))->assertSessionHasNoErrors();
    $before = $this->get(route('studio'))->inertiaProps('revision');
    $this->post(route('studio.restoreDraft'), compact('snapshot'))->assertSessionHasErrors('snapshot');
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasErrors('yaml');
    $this->post(route('studio.importYaml'), ['yaml' => file_get_contents(resource_path('oppm/fastrac_task_7_partial_progress.yaml'))])->assertSessionHasErrors('yaml');
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($before);
});

it('fails closed after expiry and restores guest copies without the original session', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'wedding'));
    $snapshot = $this->get(route('studio'))->inertiaProps('snapshot');
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    $this->flushSession();
    foreach (['studio.reset' => 'DELETE', 'studio.undo' => 'POST', 'studio.redo' => 'POST', 'studio.progress' => 'PATCH', 'studio.updateHeader' => 'PATCH'] as $name => $method) {
        $this->call($method, route($name))->assertRedirect(route('home'));
    }
    $this->postJson(route('studio.previewUpdate'))->assertGone();
    $invalid = Crypt::encryptString(json_encode(['version' => 'guest-v1', 'changes' => []], JSON_THROW_ON_ERROR));
    $this->post(route('studio.restoreDraft'), ['snapshot' => $invalid])->assertSessionHasErrors('plan');
    $this->get(route('studio'))->assertRedirect(route('home'));
    $this->post(route('studio.restoreDraft'), compact('snapshot'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('project'))->toBe('Wedding Planning');
    $this->flushSession();
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    $this->delete(route('studio.reset'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('project'))->toBe('Wedding Planning');
});

it('keeps the current session when opening the blank editor from the gallery', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'event'))->assertRedirect(route('studio'));
    $before = $this->get(route('studio'))->inertiaProps('revision');
    $this->post(route('studio.startExample', 'product'), ['blank' => true])->assertRedirect(route('studio'));
    $page = $this->get(route('studio'));
    expect($page->inertiaProps('revision'))->toBe($before)
        ->and($page->inertiaProps('startBlank'))->toBeTrue()
        ->and($this->get(route('studio'))->inertiaProps('startBlank'))->toBeFalse();
});

it('starts a personal copy on day one and preserves its own baseline', function (string $key): void {
    $this->withoutVite();
    $route = route('studio.startExample', $key);
    $this->post($route, ['mode' => 'explore'])->assertRedirect(route('studio'));
    $demo = $this->get(route('studio'))->inertiaProps();
    expect($demo['header']['day'])->toBeGreaterThan(1)
        ->and(array_sum(array_column($demo['dashboard'], 'current')))->toBeGreaterThan(0);

    $mine = ['mode' => 'mine', 'replace' => true, 'project' => 'My next project', 'leader' => 'Sam Lee', 'objective' => 'Prepare our team for opening day.'];
    $this->post($route, $mine)->assertRedirect(route('studio'));
    $page = $this->get(route('studio'))->inertiaProps();
    expect($page['personalized'])->toBeTrue()
        ->and($page['header'])->toEqual(['project' => $mine['project'], 'project_leader' => $mine['leader'], 'objective' => $mine['objective'], 'day' => 1])
        ->and($page['undoLabel'])->toBeNull()
        ->and($page['summary'])->toHaveCount(1)
        ->and($page['summary'][0]['note'])->toBe('')
        ->and(array_unique(array_column($page['risks'], 'status')))->toBe(['pending'])
        ->and(array_column($page['dashboard'], 'target'))->toBe(array_column($demo['dashboard'], 'target'))
        ->and(array_sum(array_column($page['dashboard'], 'current')))->toBe(0);
    foreach (['groups', 'roles', 'milestones', 'days', 'tasks'] as $field) {
        expect($page[$field])->toBe($demo[$field]);
    }
    foreach ($page['rows'] as $i => $row) {
        foreach (['title', 'start_month', 'end_month', 'key_results', 'raci'] as $field) {
            expect($row[$field])->toBe($demo['rows'][$i][$field]);
        }
        expect($row['completed_months'])->toBe([])->and($row['completed_key_results'])->toBe([]);
    }
    $this->patch(route('studio.progress'), ['task' => 1, 'kind' => 'day', 'marker' => 1, 'complete' => true])->assertSessionHasNoErrors();
    $this->delete(route('studio.reset'))->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($page['elements']);
    $this->post($route, ['mode' => 'explore', 'replace' => true])->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($demo['elements']);
})->with(['website', 'event', 'product', 'wedding', 'library', 'rad', 'cicd', 'pagibig']);

it('rejects incomplete personalization without replacing existing progress', function (): void {
    $this->withoutVite();
    $route = route('studio.startExample', 'website');
    $this->post($route, ['mode' => 'explore']);
    $revision = $this->get(route('studio'))->inertiaProps('revision');
    $this->post($route, ['mode' => 'mine', 'replace' => true, 'leader' => '   '])->assertSessionHasErrors(['project', 'leader', 'objective']);
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($revision);
});

it('fits a personal project to the same inclusive dates in preview, Studio, PDF and YAML', function (string $key): void {
    $this->withoutVite();
    $window = ['start_date' => '2027-01-02', 'end_date' => '2027-01-24', 'exclude_weekends' => 1];
    $schedule = $this->getJson(route('studio.exampleSchedule', ['example' => $key] + $window))->assertOk()->json();
    expect($schedule['dates'])->toHaveCount(15)
        ->and($schedule['dates'][0])->toBe('2027-01-04')
        ->and($schedule['dates'][5])->toBe('2027-01-11')
        ->and(last($schedule['dates']))->toBe('2027-01-22')
        ->and(last($schedule['milestones'])['start'])->toBe(15);

    $data = ['mode' => 'mine', 'project' => 'Field trial', 'leader' => 'Sam', 'objective' => 'Run the pilot', 'budget' => 25000] + $window;
    $this->post(route('studio.startExample', $key), $data)->assertSessionHasNoErrors();
    $page = $this->get(route('studio'))->inertiaProps();
    expect($page['days'])->toBe(15)
        ->and($page['dates'][5])->toBe('11 Jan')
        ->and(last($page['dashboard']))->toMatchArray(['label' => 'Budget spent', 'current' => 0, 'target' => 25000, 'currency' => true])
        ->and(array_column($page['elements'], 'text'))->toContain('4 Jan 2027', '22 Jan', '$25,000');
    foreach ($schedule['tasks'] as $i => $task) {
        expect($page['rows'][$i])->toMatchArray(['start_month' => $task['start'], 'end_month' => $task['end']]);
    }
    $pdf = $this->get(route('studio.pdf'))->assertOk()->getContent();
    $text = str_replace("\0", '', pdfPageCommands($pdf));
    expect($text)->toContain('4 Jan 2027', '22 Jan', '$25,000');
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($page['elements']);
    $this->delete(route('studio.reset'))->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($page['elements']);
})->with(['website', 'event', 'product', 'wedding', 'library', 'rad', 'cicd', 'pagibig']);

it('checks the project window, milestones and optional whole dollar budget', function (): void {
    $this->withoutVite();
    $data = ['mode' => 'mine', 'project' => 'Trial', 'leader' => 'Sam', 'objective' => 'Close', 'start_date' => '2027-01-01', 'end_date' => '2027-01-14'];
    $url = route('studio.startExample', 'website');
    foreach ([['period_days' => 4], ['budget' => 0], ['budget' => -2], ['budget' => 1.5], ['end_date' => '2026-12-30'], ['end_date' => '2027-02-28'], ['end_date' => '2027-01-01'], ['end_date' => '2027-01-03', 'exclude_weekends' => true]] as $invalid) {
        $this->post($url, $invalid + $data)->assertSessionHasErrors(array_key_first($invalid));
    }
    $this->post($url, $data)->assertSessionHasNoErrors();
    $plan = $this->get(route('studio'))->inertiaProps();
    expect($plan['dates'][1])->toBe('2 Jan')->and($plan['dashboard'])->toHaveCount(3)
        ->and($plan['risks'][0]['review_day'])->toBe(7);
});

it('keeps grouped calendar ranges and clipped deadlines through export', function (int $size, bool $skip, array $starts, array $ends): void {
    $this->withoutVite();
    $window = ['start_date' => '2026-12-31', 'end_date' => '2027-01-11', 'period_days' => $size, 'exclude_weekends' => (int) $skip];
    $schedule = $this->getJson(route('studio.exampleSchedule', ['example' => 'website'] + $window))->assertOk()->json();
    expect($schedule['dates'])->toEqual($starts)->and($schedule['ends'])->toEqual($ends);
    $this->post(route('studio.startExample', 'website'), $window + ['mode' => 'mine', 'project' => 'Trial', 'leader' => 'Sam', 'objective' => 'Run trial'])->assertSessionHasNoErrors();
    $page = $this->get(route('studio'))->inertiaProps();
    expect(last($page['dates']))->toBe('11 Jan');
    expect(array_column($page['elements'], 'text'))->toContain('11 Jan');
    expect($page['periodDays'])->toBe($size)->and($page['days'])->toBe(count($starts))->and(implode(' ', array_column($page['elements'], 'text')))->toContain('11 Jan');
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($page['elements']);
})->with([
    [3, true, ['2026-12-31', '2027-01-05', '2027-01-08'], ['2027-01-04', '2027-01-07', '2027-01-11']],
    [7, true, ['2026-12-31', '2027-01-07'], ['2027-01-06', '2027-01-11']],
    [7, false, ['2026-12-31', '2027-01-07'], ['2027-01-06', '2027-01-11']],
]);

it('selects the finest readable interval and supports manual long ranges', function (string $end, int|string $requested, int $size, int $count): void {
    $window = ['period_days' => $requested, 'start_date' => '2027-01-04', 'end_date' => $end, 'exclude_weekends' => 1];
    $preview = $this->getJson(route('studio.exampleSchedule', ['example' => 'library'] + $window))->assertOk()->json();
    expect($preview['periodDays'])->toBe($size)->and($preview['dates'])->toHaveCount($count)->and(last($preview['ends']))->toBe($end);
    if ($size === 31) {
        expect($preview['ends'][0])->toBe('2027-01-29')->and($preview['dates'][4])->toBe('2027-05-03');
    }
})->with([['2027-01-22', 'auto', 1, 15], ['2027-02-26', 'auto', 3, 14], ['2027-04-30', 'auto', 7, 17], ['2027-09-30', 'auto', 14, 20], ['2027-12-31', 'auto', 31, 12], ['2027-12-31', 14, 14, 26], ['2027-06-30', 31, 31, 6], ['2029-12-31', 'auto', 31, 36]]);

it('preserves calendar months and non-dollar budget edits through YAML', function (): void {
    $this->withoutVite();
    $data = ['mode' => 'mine', 'project' => 'Festival', 'leader' => 'Sam', 'objective' => 'Run festival', 'period_days' => 'auto', 'start_date' => '2027-01-04', 'end_date' => '2027-12-31', 'currency_code' => 'PHP', 'budget' => 25000];
    $url = route('studio.startExample', 'event');
    $this->post($url, ['currency_code' => 'XYZ'] + $data)->assertSessionHasErrors('currency_code');
    $this->post($url, ['end_date' => '2030-01-04'] + $data)->assertSessionHasErrors('end_date');
    $this->post($url, $data)->assertSessionHasNoErrors();
    $page = $this->get(route('studio'))->inertiaProps();
    expect($page['days'])->toBe(12)->and(last($page['dashboard'])['currency_code'])->toBe('PHP');
    $measures = $page['dashboard'];
    $measures[array_key_last($measures)]['current'] = 500;
    $this->patch(route('studio.updateDashboard'), compact('measures'))->assertSessionHasNoErrors();
    $yaml = $this->get(route('studio.exportYaml'))->getContent();
    $this->post(route('studio.importYaml'), compact('yaml'))->assertSessionHasNoErrors();
    expect(array_column($this->get(route('studio'))->inertiaProps('elements'), 'text'))->toContain('PHP 500', 'PHP 25,000', 'Dec 27');
});

it('uses a weekly example for the housing journey and keeps the buyer in control', function (): void {
    $this->withoutVite();
    $examples = $this->get(route('home'))->inertiaProps('examples');
    expect(last($examples))->toMatchArray(['key' => 'pagibig', 'duration' => '16 weeks', 'days' => 112, 'tasks' => 20]);
    $this->post(route('studio.startExample', 'pagibig'))->assertSessionHasNoErrors();
    $page = $this->get(route('studio'))->inertiaProps();
    expect($page['periodDays'])->toBe(7)->and($page['roles'][0]['name'])->toBe('Buyer');
    expect(implode(' ', array_column($page['rows'], 'title')))->toContain('KYC', 'seminar', 'income proof', 'loan papers', 'keys');
});

it('summarizes active work and prints a different saved draft without replacing it', function (): void {
    $this->withoutVite();
    expect($this->get(route('home'))->inertiaProps('activePlan'))->toBeNull();
    $this->post(route('studio.startExample', 'website'), ['mode' => 'mine', 'project' => 'Harbor Books', 'leader' => 'Mia', 'objective' => 'Launch', 'budget' => 25000, 'currency_code' => 'PHP']);
    $this->patch(route('studio.progress'), ['task' => 1, 'kind' => 'day', 'marker' => 1, 'complete' => true])->assertSessionHasNoErrors();
    $plan = $this->get(route('studio'))->inertiaProps();
    $snapshot = $plan['snapshot'];
    $summary = $this->get(route('home'))->inertiaProps('activePlan');
    expect($summary)->toMatchArray(['project' => 'Harbor Books', 'stats' => $plan['currentStats'], 'revision' => $plan['revision'], 'budget' => 'PHP 25,000'])->not->toHaveKey('snapshot');
    $this->post(route('studio.startExample', 'event'), ['replace' => true]);
    $current = $this->get(route('studio'))->inertiaProps('revision');
    $this->post(route('studio.savedPdf'), compact('snapshot'))->assertDownload('harbor-books-day-1-A4-color.pdf');
    $this->post(route('studio.restoreDraft'), ['snapshot' => $snapshot, 'expectedRevision' => $plan['revision']])->assertSessionHasErrors('snapshot');
    $this->postJson(route('studio.savedPdf'), ['snapshot' => 'invalid'])->assertUnprocessable();
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($current);
    $this->post(route('studio.restoreDraft'), ['snapshot' => $snapshot, 'expectedRevision' => $current])->assertSessionHasNoErrors();
    expect($this->get(route('home'))->inertiaProps('activePlan'))->toEqual($summary);
    $this->flushSession();
    $this->post(route('studio.savedPdf'), compact('snapshot'))->assertDownload('harbor-books-day-1-A4-color.pdf');
    expect($this->get(route('home'))->inertiaProps('activePlan'))->toBeNull();
    $this->post(route('studio.restoreDraft'), ['snapshot' => $snapshot, 'expectedRevision' => 'none'])->assertSessionHasNoErrors();
    expect($this->get(route('home'))->inertiaProps('activePlan'))->toEqual($summary);
});

it('signals autosave only for new personal plans and committed guest changes', function (): void {
    $this->withoutVite();
    $read = fn () => $this->get(route('studio'))->assertOk()->inertiaProps();
    $this->post(route('studio.startExample', 'website'));
    $demo = $read();
    expect($demo['autosaveFrom'])->toBeNull();
    $this->patch(route('studio.progress'), ['task' => 5, 'kind' => 'day', 'marker' => 7, 'complete' => true])->assertSessionHasNoErrors();
    $updated = $read();
    expect($updated['autosaveFrom'])->toBe($demo['revision'])->and($read()['autosaveFrom'])->toBeNull();
    $this->post(route('studio.undo'));
    expect($read()['autosaveFrom'])->toBe($updated['revision']);
    $this->post(route('studio.redo'));
    expect($read()['autosaveFrom'])->toBe($demo['revision']);
    $this->post(route('studio.startExample', 'wedding'), ['mode' => 'mine', 'project' => 'Reception', 'leader' => 'Sam', 'objective' => 'Plan the day', 'replace' => true]);
    $mine = $read();
    expect($mine['autosaveFrom'])->toBe('empty');
    $this->post(route('studio.restoreDraft'), ['snapshot' => $updated['snapshot']]);
    expect($read()['autosaveFrom'])->toBeNull();
    $this->delete(route('studio.reset'));
    expect($read()['autosaveFrom'])->toBeNull();
});

it('resumes only an unchanged demo after a lost response without replacing work', function (): void {
    $this->withoutVite();
    $url = route('studio.startExample', 'website');
    $this->post($url, ['mode' => 'explore'])->assertRedirect(route('studio'));
    $retry = ['mode' => 'explore', 'retry' => true, 'replace' => false];
    $this->post($url, $retry)->assertSessionHasNoErrors()->assertRedirect(route('studio'));
    $this->post(route('studio.startExample', 'event'), $retry)->assertSessionHasErrors('example');
    $this->patch(route('studio.progress'), ['task' => 5, 'kind' => 'day', 'marker' => 7, 'complete' => true])->assertSessionHasNoErrors();
    $revision = $this->get(route('studio'))->inertiaProps('revision');
    $this->post($url, $retry)->assertSessionHasErrors('example');
    expect($this->get(route('studio'))->inertiaProps('revision'))->toBe($revision);
});

it('publishes all three illustrated reviews without exposing guest drafts', function (): void {
    $this->withoutVite();
    app()->instance('env', 'production');
    $response = $this->get(route('article'))->assertOk()->assertDontSee('FASTrAC');
    $sections = $response->inertiaProps('sections');
    expect($sections)->toHaveCount(6)
        ->and($sections[0]['heading'])->toBe('On schedule. Off target.')
        ->and($sections[3]['html'])->toContain('<table>', '16 orders')
        ->and($response->inertiaProps('activePlan'))->toBeNull();
    foreach ($response->inertiaProps('reviews') as $index => $review) {
        expect($sections[$index + 2]['heading'])->toStartWith('Day '.$review['day'].' ·')
            ->and($review['elements'])->not->toBeEmpty();
    }
    expect(array_column($response->inertiaProps('reviews'), 'score'))->toBe(['0 / 100 paid orders', '24 / 100 paid orders', '49 / 100 paid orders']);
});

it('serves a shareable publications page in production without a guest plan', function (): void {
    $this->withoutVite();
    app()->instance('env', 'production');
    $this->get(route('publications'))->assertOk()
        ->assertSee('property="og:title" content="Publications · OPPM Studio"', false)
        ->assertSee('rel="canonical" href="'.route('publications').'"', false)
        ->assertInertia(fn ($page) => $page->component('Publications')->missing('activePlan')->missing('elements'));
});

it('opens only the public Day 14 rehearsal without replacing a workspace', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'library'))->assertRedirect(route('studio'));
    app()->instance('env', 'production');
    $this->get(route('myProjects'))->assertNotFound();
    $draft = session('studio.guest.v1');
    expect($draft)->toBeArray();
    $response = $this->get(route('rehearsal'))->assertOk()->assertSessionHas('studio.guest.v1', $draft);
    expect($response->inertiaProps('reviews')[14]['metrics'][2]['current'])->toEqual(24)
        ->and($response->inertiaProps('elements'))->not->toBeEmpty();
    $this->flushSession();
    $this->get(route('rehearsal'))->assertOk()->assertSessionMissing('studio.guest.v1')->assertDontSee('FASTrAC');
});
