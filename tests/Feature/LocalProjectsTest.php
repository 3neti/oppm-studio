<?php

use App\Http\Middleware\RequireStudioPlan;
use App\Services\ChildEscalations;
use App\Services\LocalProjects;
use App\Services\StudioExamples;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    $this->withSession(['_token' => 'local-test'])->withHeader('X-CSRF-TOKEN', 'local-test');
    Storage::fake('local')->put('projects/catalog.enc', Crypt::encryptString(json_encode(['private1' => ['title' => 'Private sample', 'description' => 'Local workspace', 'yaml' => file_get_contents(resource_path('oppm/first_100_orders_day_14.yaml')), 'pdf' => base64_encode('%PDF-test')]], JSON_THROW_ON_ERROR)));
});

it('opens local projects without exposing the source or replacing changes silently', function (): void {
    app()->instance('env', 'local');
    $page = $this->get(route('myProjects'))->assertOk()->assertDontSee('Paid orders')->assertDontSee('PDF-test');
    expect($page->inertiaProps('projects.0.title'))->toBe('Private sample');
    $this->get(route('localReference', 'private1'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('localReference', 'unknown'))->assertNotFound();
    $this->post(route('openLocalProject', 'unknown'))->assertNotFound();
    $url = route('openLocalProject', 'private1');
    $body = ['revision' => $page->inertiaProps('revision')];
    $this->post($url, $body)->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('header.day'))->toBe(14);
    $this->post($url, $body + ['replace' => true])->assertSessionHasErrors('plan');
    $this->post($url, ['revision' => $this->get(route('myProjects'))->inertiaProps('revision')])->assertSessionHasErrors('plan');
    $this->get(route('home'))->assertDontSee('Private sample');
});
it('hides the library outside local development and rejects remote requests', function (string $env, string $ip): void {
    app()->instance('env', $env);
    $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    $this->get(route('myProjects'))->assertNotFound();
    $this->post(route('openLocalProject', 'private1'))->assertNotFound();
    $this->get(route('localReference', 'private1'))->assertNotFound();
    $page = $this->get(route('home'))->assertOk()->assertDontSee('Private sample');
    expect($page->inertiaProps('localProjects'))->toBeFalse();
})->with([['production', '127.0.0.1'], ['staging', '127.0.0.1'], ['local', '192.0.2.5']]);

it('persists separate encrypted work and undo stacks through a new session and isolates guest imports', function (): void {
    app()->instance('env', 'local');
    $disk = Storage::disk('local');
    $catalog = json_decode(Crypt::decryptString($disk->get('projects/catalog.enc')), true);
    $catalog['second'] = $catalog['private1'];
    $original = Crypt::encryptString(json_encode($catalog, JSON_THROW_ON_ERROR));
    $disk->put('projects/catalog.enc', $original);
    $open = function (string $key) {
        $revision = $this->get(route('myProjects'))->inertiaProps('revision');
        $this->post(route('openLocalProject', $key), ['revision' => $revision, 'replace' => true])->assertRedirect(route('studio'));

        return $this->get(route('studio'))->assertOk();
    };
    $editor = function ($page) {
        $meta = $page->inertiaProps('localProject');

        return $this->withHeader('X-Studio-Project', $meta['key'].':'.$meta['version']);
    };
    foreach (['private1' => 'First local edit', 'second' => 'Second local edit'] as $key => $name) {
        $page = $open($key);
        $editor($page)->patch(route('studio.updateHeader'), ['project' => $name] + $page->inertiaProps('header'))->assertRedirect(route('studio'));
        $disk->assertExists("projects/$key.working.enc");
        expect($disk->get("projects/$key.working.enc"))->not->toContain($name);
    }
    expect($disk->get('projects/catalog.enc'))->toBe($original);
    $this->flushSession();
    $this->withSession(['_token' => 'local-test']);
    $first = $open('private1');
    expect($first->inertiaProps('project'))->toBe('First local edit');
    $editor($first)->post(route('studio.undo'))->assertRedirect(route('studio'));
    $second = $open('second');
    expect($second->inertiaProps('project'))->toBe('Second local edit');
    $editor($first)->post(route('studio.undo'))->assertRedirect(route('myProjects'));
    expect($this->get(route('studio'))->inertiaProps('project'))->toBe('Second local edit');
    $first = $open('private1');
    expect($first->inertiaProps('redoLabel'))->not->toBeNull();
    $editor($first)->post(route('studio.redo'))->assertRedirect(route('studio'));
    $this->post(route('studio.importYaml'), ['yaml' => $catalog['private1']['yaml']])->assertRedirect(route('studio'));
    expect($this->get(route('studio'))->inertiaProps('localProject'))->toBeNull();
    expect($open('private1')->inertiaProps('project'))->toBe('First local edit');
});

it('refuses to overwrite a later save from another session', function (): void {
    app()->instance('env', 'local');
    $revision = $this->get(route('myProjects'))->inertiaProps('revision');
    $this->post(route('openLocalProject', 'private1'), compact('revision'))->assertRedirect(route('studio'));
    $page = $this->get(route('studio'));
    $state = ['draft' => session(RequireStudioPlan::DRAFT), 'undo' => [], 'redo' => []];
    $state['draft']['header'] = ['project' => 'Newer title'] + $page->inertiaProps('header');
    app(LocalProjects::class)->save($page->inertiaProps('localProject'), $state);
    $this->withHeader('X-Studio-Project', 'private1:initial')->patch(route('studio.updateHeader'), ['project' => 'Stale title'] + $page->inertiaProps('header'))->assertRedirect(route('myProjects'))->assertSessionHas('saveError');
    expect(app(LocalProjects::class)->saved('private1')['draft']['header']['project'])->toBe('Newer title');
    expect($this->get(route('studio'))->inertiaProps('project'))->toBe($page->inertiaProps('project'));
});

it('follows a stable task key between local plans and keeps their histories separate', function (): void {
    app()->instance('env', 'local');
    $disk = Storage::disk('local');
    $item = json_decode(Crypt::decryptString($disk->get('projects/catalog.enc')), true)['private1'];
    $disk->put('projects/catalog.enc', Crypt::encryptString(json_encode(['fastrac' => $item, 'task7' => $item], JSON_THROW_ON_ERROR)));
    $this->post(route('openLocalProject', 'fastrac'), ['revision' => $this->get(route('myProjects'))->inertiaProps('revision')])->assertRedirect(route('studio'));
    $page = $this->get(route('studio'));
    expect($page->inertiaProps('projectLink.row'))->toBe(7);
    $this->withHeader('X-Studio-Project', 'fastrac:initial')->patch(route('studio.reorderTask'), ['from' => 7, 'to' => 3])->assertRedirect(route('studio'));
    foreach (['task7' => 'Focus', 'fastrac' => 'Paper'] as $key => $mode) {
        $page = $this->get(route('studio'));
        expect($page->inertiaProps('projectLink.target'))->toBe($key)
            ->and($page->inertiaProps('projectLink.row'))->toBe(3);
        $meta = $page->inertiaProps('localProject');
        $body = ['revision' => $page->inertiaProps('revision'), 'replace' => true, 'linkedView' => $mode];
        $this->withHeader('X-Studio-Project', 'stale')->post(route('openLocalProject', $key), $body)->assertSessionHasErrors('plan');
        $this->withHeader('X-Studio-Project', $meta['key'].':'.$meta['version'])->post(route('openLocalProject', $key), $body)->assertRedirect(route('studio'));
        $result = $this->get(route('studio'));
        expect($result->inertiaProps('linkedView'))->toBe($mode)->and($result->inertiaProps('taskKeys.2'))->toBe($key === 'fastrac' ? 6 : 2);
    }
});

it('reports the latest child without changing the active parent or exposing a draft', function (): void {
    app()->instance('env', 'local');
    $disk = Storage::disk('local');
    $item = json_decode(Crypt::decryptString($disk->get('projects/catalog.enc')), true)['private1'];
    $disk->put('projects/catalog.enc', Crypt::encryptString(json_encode(['fastrac' => $item, 'task7' => $item], JSON_THROW_ON_ERROR)));
    $url = route('childReport');
    $this->get($url)->assertNotFound();
    $this->post(route('openLocalProject', 'fastrac'), ['revision' => $this->get(route('myProjects'))->inertiaProps('revision')])->assertRedirect(route('studio'));
    $parent = session(RequireStudioPlan::DRAFT);
    $this->getJson($url)->assertOk()->assertJsonPath('savedAt', null)->assertJsonPath('period', 14)->assertJsonPath('deadline', 30)->assertJsonPath('metrics.2.current', 24)->assertJsonPath('risks.0.status', 'immediate')->assertJsonMissingPath('draft')->assertJsonMissingPath('undo')->assertJsonStructure(['forecast', 'counts', 'total']);
    $draft = $parent;
    $draft['source']['dashboard'][2]['current'] = 29;
    $meta = app(LocalProjects::class)->save(['key' => 'task7', 'version' => 'initial', 'savedAt' => null], ['draft' => $draft, 'undo' => [], 'redo' => []]);
    $this->getJson($url)->assertOk()->assertJsonPath('metrics.2.current', 29)->assertJsonPath('savedAt', $meta['savedAt'])->assertSessionHas(RequireStudioPlan::DRAFT, $parent)->assertSessionHas(LocalProjects::ACTIVE.'.key', 'fastrac');
    app()->instance('env', 'production');
    $this->get($url)->assertNotFound();
});

it('distinguishes plan conflicts from escalation needs and clears resolved flags', function (): void {
    $examples = app(StudioExamples::class);
    $parent = $examples->plan('orders-14');
    $child = $examples->plan('orders-14');
    $task = $parent->initiatives[6];
    $task->on_hold = true;
    $task->start_month = 1;
    $task->end_month = 16;
    $child->timeline->horizon_months = 21;
    $metric = $child->dashboard[0];
    $metric->label = 'Total received';
    $metric->target = '$200,000';
    $metric->current = '$50,000';
    $checks = app(ChildEscalations::class);
    $flags = $checks->compare($parent, 7, $child, ['complete' => 3, 'in_progress' => 2], 21);
    expect(array_column($flags, 'kind'))->toBe(['Mismatch', 'Mismatch', 'Escalate', 'Escalate', 'Escalate'])
        ->and($flags[0]['title'])->toContain('on hold')
        ->and($flags[1]['title'])->toContain('16-day window by 5 days')
        ->and($flags[3]['title'])->toContain('$150,000');
    $task->on_hold = false;
    $task->end_month = 21;
    $task->recordAccomplishments(range(1, 21));
    $metric->current = $metric->target;
    foreach ($child->risks as $risk) {
        $risk->status = 'resolved';
    }
    $complete = ['complete' => $child->initiatives->count()];
    expect($checks->compare($parent, 7, $child, $complete, 21))->toBeEmpty();
    $parent->timeline->start_date = '2026-12-01';
    $child->timeline->start_date = '2026-12-03';
    expect($checks->compare($parent, 7, $child, $complete, 21)[0]['title'])->toContain('23 Dec 2026', '21 Dec 2026');
});

it('acknowledges and assigns once then requires a result until a later review closes it', function (): void {
    app()->instance('env', 'local');
    $disk = Storage::disk('local');
    $item = json_decode(Crypt::decryptString($disk->get('projects/catalog.enc')), true)['private1'];
    $child = $item;
    $child['yaml'] = str_replace('Ana Reyes', 'Child lead', $item['yaml']);
    $disk->put('projects/catalog.enc', Crypt::encryptString(json_encode(['fastrac' => $item, 'task7' => $child], JSON_THROW_ON_ERROR)));
    $this->post(route('openLocalProject', 'fastrac'), ['revision' => $this->get(route('myProjects'))->inertiaProps('revision')])->assertRedirect(route('studio'));
    $send = function (string $route, array $data) {
        $page = $this->get(route('studio'));
        $meta = $page->inertiaProps('localProject');

        return $this->withHeader('X-Studio-Project', $meta['key'].':'.$meta['version'])->post(route('studio.'.$route), $data + ['revision' => $page->inertiaProps('revision')]);
    };
    $issue = $this->getJson(route('childReport'))->json('flags.0.issue');
    $ack = ['issue' => $issue, 'step' => 'acknowledge', 'date' => '2027-01-02'];
    $request = ['step' => 'request', 'action' => 'Propose a recovery schedule', 'due' => '2027-01-08'] + $ack;
    $send('recordEscalation', $request)->assertSessionHasErrors('issue');
    $send('recordEscalation', ['issue' => str_repeat('0', 64)] + $ack)->assertSessionHasErrors('issue');
    $send('recordEscalation', $ack)->assertSessionHasNoErrors();
    $send('recordEscalation', $ack)->assertSessionHasErrors('issue');
    $send('recordEscalation', ['due' => '2027-01-01'] + $request)->assertSessionHasErrors('due');
    $send('recordEscalation', $request)->assertSessionHasNoErrors();
    $send('recordEscalation', $request)->assertSessionHasErrors('issue');
    $entry = $this->get(route('studio'))->inertiaProps('escalations.0');
    expect($entry['owner'])->toBe('Child lead')->and($entry['by'])->toBe('Ana Reyes')->and($entry['due'])->toBe('2027-01-08');
    $disk->assertMissing('projects/task7.working.enc');
    $review = ['date' => '2027-01-03', 'next' => '2027-01-10', 'results' => [], 'commitments' => []];
    $send('recordReview', $review)->assertSessionHasErrors('escalationResults');
    $send('recordReview', $review + ['escalationResults' => [$entry['id'] => 'Carry forward']])->assertSessionHasNoErrors();
    $this->flushSession();
    $this->withSession(['_token' => 'local-test']);
    $this->post(route('openLocalProject', 'fastrac'), ['revision' => $this->get(route('myProjects'))->inertiaProps('revision')])->assertRedirect(route('studio'));
    $next = ['date' => '2027-01-10', 'next' => '2027-01-17'] + $review;
    $send('recordReview', $next)->assertSessionHasErrors('escalationResults');
    $send('recordReview', $next + ['escalationResults' => [$entry['id'] => 'Done']])->assertSessionHasNoErrors();
    $page = $this->get(route('studio'));
    expect($page->inertiaProps('escalations.0.closedOn'))->toBe('2027-01-10')->and($page->inertiaProps('weeklyReviews.0.escalationResults')[$entry['id']])->toBe('Carry forward');
    $revision = $page->inertiaProps('revision');
    $comparison = route('studio.compareMeetings', ['earlier' => '2027-01-03', 'later' => '2027-01-10', 'revision' => $revision]);
    $disk->delete('projects/catalog.enc');
    $pair = $this->getJson($comparison)->assertOk()->json('linked');
    expect(json_encode($pair[0]))->toContain('Propose a recovery schedule')->toContain('Open   1')->not->toContain('history');
    expect(json_encode($pair[1]))->toContain('Open   0')->toContain('Verified closures   0');
    foreach (['2027-01-03', '2027-01-10'] as $meeting) {
        $this->get(route('studio.pdf', ['revision' => $revision, 'meeting' => $meeting, 'historical' => 1, 'packet' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
    $disk->put('projects/catalog.enc', Crypt::encryptString(json_encode(['fastrac' => $item, 'task7' => $child], JSON_THROW_ON_ERROR)));
    $send('recordReview', ['date' => '2027-01-17', 'next' => '2027-01-24'] + $review)->assertSessionHasNoErrors();
});

it('exchanges versioned recovery plans and verifies closure across linked projects', function (bool $evidence): void {
    app()->instance('env', 'local');
    $disk = Storage::disk('local');
    $item = json_decode(Crypt::decryptString($disk->get('projects/catalog.enc')), true)['private1'];
    $child = $item;
    $child['yaml'] = str_replace('Ana Reyes', 'Child lead', $item['yaml']);
    $disk->put('projects/catalog.enc', Crypt::encryptString(json_encode(['fastrac' => $item, 'task7' => $child], JSON_THROW_ON_ERROR)));
    $open = function (string $key): array {
        $this->post(route('openLocalProject', $key), ['revision' => $this->get(route('myProjects'))->inertiaProps('revision'), 'replace' => true])->assertRedirect(route('studio'));

        return $this->get(route('studio'))->inertiaProps('recoveries');
    };
    $send = function (string $route, array $body) {
        $page = $this->get(route('studio'));
        $active = $page->inertiaProps('localProject');

        return $this->withHeader('X-Studio-Project', $active['key'].':'.$active['version'])->post(route('studio.'.$route), $body + ['revision' => $page->inertiaProps('revision')]);
    };
    expect($open('fastrac'))->toBeEmpty();
    $issue = $this->getJson(route('childReport'))->json('flags.0.issue');
    $ack = ['step' => 'acknowledge', 'issue' => $issue, 'date' => '2026-12-29'];
    $send('recordEscalation', $ack)->assertSessionHasNoErrors();
    $send('recordEscalation', ['step' => 'request', 'due' => '2027-01-04', 'action' => 'Revise schedule'] + $ack)->assertSessionHasNoErrors();
    $request = $this->get(route('studio'))->inertiaProps('recoveries.0');
    $post = fn (array $thread, array $body) => $send('recordRecovery', $body + ['id' => $thread['id'], 'version' => $thread['version']]);
    $submit = ['step' => 'submit', 'plan' => 'First draft', 'finish' => '2027-01-03'];
    $post($request, $submit)->assertSessionHasErrors('step');
    $open('task7');
    $post($request, ['finish' => '2026-12-01'] + $submit)->assertSessionHasErrors('finish');
    $post($request, $submit)->assertSessionHasNoErrors();
    $first = $this->get(route('studio'))->inertiaProps('recoveries.0');
    $post($first, ['step' => 'accept'])->assertSessionHasErrors('step');
    $open('fastrac');
    $post($first, ['step' => 'reopen'])->assertSessionHasErrors('feedback');
    $post($first, ['step' => 'reopen', 'feedback' => 'Name a tester'])->assertSessionHasNoErrors();
    $second = $open('task7')[0];
    expect($second['status'])->toBe('Reopened');
    $post($second, ['plan' => 'QA lead tests the kit'] + $submit)->assertSessionHasNoErrors();
    $latest = $open('fastrac')[0];
    $post($first, ['step' => 'accept'])->assertSessionHasErrors('step');
    $post($latest, ['step' => 'accept'])->assertSessionHasNoErrors();
    $accepted = $open('task7')[0];
    expect($accepted['status'])->toBe('Accepted')->and($accepted['closedOn'])->toBeNull()
        ->and(array_column($accepted['history'], 'actor'))->toBe(['Child lead', 'Ana Reyes', 'Child lead', 'Ana Reyes']);
    if ($evidence) {
        $submission = ['step' => 'evidence', 'completed' => '2027-01-02', 'reference' => 'QA-01', 'evidence' => 'QA lead verified the kit.'];
        $close = ['step' => 'close', 'review' => 'Confirmed both reports.'];
        $post($accepted, ['completed' => '2026-12-01'] + $submission)->assertSessionHasErrors('completed');
        $post($accepted, ['reference' => ''] + $submission)->assertSessionHasErrors('reference');
        $post($accepted, $close)->assertSessionHasErrors('step');
        $post($accepted, $submission)->assertSessionHasNoErrors();
        $firstEvidence = $open('fastrac')[0];
        expect($firstEvidence['status'])->toBe('Evidence submitted');
        $send('recordReview', ['date' => '2027-01-03', 'next' => '2027-01-10', 'results' => [], 'commitments' => [], 'escalationResults' => [$accepted['id'] => 'Done']])->assertSessionHasErrors('escalationResults');
        $post($firstEvidence, ['step' => 'close'])->assertSessionHasErrors('review');
        $post($firstEvidence, ['step' => 'reopen', 'feedback' => 'Include signed report'])->assertSessionHasNoErrors();
        $returned = $open('task7')[0];
        expect($returned['status'])->toBe('Evidence returned');
        $post($returned, ['reference' => 'QA-02'] + $submission)->assertSessionHasNoErrors();
        $final = $open('fastrac')[0];
        $post($firstEvidence, $close)->assertSessionHasErrors('step');
        $post($final, $close)->assertSessionHasNoErrors();
        $closed = $open('task7')[0];
        expect($closed['closedOn'])->not->toBeNull()->and($closed['status'])->toBe('Closed')->and(array_column($closed['history'], 'reference'))->toBe(['QA-01', 'QA-02']);
        $open('fastrac');
        expect($this->get(route('studio'))->inertiaProps('escalations.0.closedOn'))->toBe($closed['closedOn']);
        $this->getJson(route('childReport'))->assertOk()->assertJsonPath('recoveries.0.status', 'Closed')->assertJsonPath('recoveries.0.closedOn', $closed['closedOn'])->assertJsonPath('revision', $this->get(route('studio'))->inertiaProps('revision'))->assertJsonStructure(['parentStatus', 'counts', 'flags']);
        $report = $this->getJson(route('childReport'))->json();
        $query = ['revision' => $report['revision'], 'consolidated' => $report['digest']];
        foreach ([0, 1] as $packet) {
            $this->get(route('studio.pdf', $query + ['packet' => $packet]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->getJson(route('studio.pdf', ['consolidated' => str_repeat('a', 64)] + $query))->assertStatus(409);
        $this->getJson(route('studio.pdf', $query + ['meeting' => '2026-12-21']))->assertSessionHasErrors('consolidated');
        $post($closed, ['step' => 'reopen', 'feedback' => 'Correct the serial number'])->assertSessionHasNoErrors();
        expect($this->get(route('studio'))->inertiaProps('escalations.0.closedOn'))->toBeNull();
        $this->getJson(route('childReport'))->assertJsonPath('recoveries.0.status', 'Evidence returned')->assertJsonPath('recoveries.0.closedOn', null);
        expect($open('task7')[0]['status'])->toBe('Evidence returned');

        return;
    }
    $open('fastrac');
    $post($accepted, ['step' => 'reopen', 'feedback' => 'Add evidence'])->assertSessionHasNoErrors();
    expect($open('task7')[0]['status'])->toBe('Reopened');
})->with(['plan revision' => false, 'evidence review' => true]);
