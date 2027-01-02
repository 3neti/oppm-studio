<?php

use App\Http\Middleware\RequireStudioPlan;
use App\Services\LocalProjects;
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
