<?php

use App\Services\WorkPlanRenderer;
use Illuminate\Support\Facades\File;

it('exposes only the guest workspace and health check outside development', function (string $environment): void {
    $this->withoutVite();
    app()->instance('env', $environment);
    foreach (['/register', '/login', '/forgot-password', '/dashboard', '/settings/profile'] as $path) {
        $this->get($path)->assertNotFound();
    }
    $this->post('/register')->assertNotFound();
    $this->get('/up')->assertOk();
    config(['session.lifetime' => 45]);
    expect($this->get(route('home'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->inertiaProps('sessionMinutes'))->toBe(45);
    $this->post(route('studio.startExample', 'website'), ['_token' => csrf_token()])->assertRedirect(route('studio'));
    $this->get(route('studio'))->assertOk();
    $this->get(route('studio.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
})->with(['staging', 'production']);

it('uses a fallback when the configured font directory is missing', function (): void {
    config(['app.oppm_font_directory' => storage_path('framework/testing/missing-fonts')]);
    $pdf = app(WorkPlanRenderer::class)->render(blank: true);
    expect($pdf)->toStartWith('%PDF-')->toContain('Helvetica');
});

it('limits repeated PDF downloads independently of schedule previews', function (): void {
    $this->post(route('studio.startExample', 'website'));
    for ($i = 0; $i < 30; $i++) {
        $this->get(route('studio.blankPdf'))->assertOk();
    }
    $this->get(route('studio.pdf'))->assertTooManyRequests();
    $this->getJson(route('studio.exampleSchedule', ['example' => 'website', 'start_date' => '2027-01-01', 'end_date' => '2027-01-15']))->assertOk();
});

it('clears a guest session, including history, even without a current plan', function (): void {
    $this->withoutVite();
    $this->post(route('studio.startExample', 'website'))->assertRedirect();
    $this->get(route('studio'))->assertOk()->assertInertia(fn ($page) => $page->where('sessionMinutes', 120));
    $id = session()->getId();
    $token = session()->token();
    $this->withSession(['studio.guest.v1_undo' => ['old'], 'studio.guest.v1_redo' => ['old']])
        ->deleteJson(route('studio.clearGuestData'))->assertNoContent()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSessionMissing('studio.guest.v1')
        ->assertSessionMissing('studio.guest.v1_undo')
        ->assertSessionMissing('studio.guest.v1_redo');
    expect(session()->getId())->not->toBe($id)->and(session()->token())->not->toBe($token);
    $this->getJson(route('studio.exportYaml'))->assertGone();
    $this->deleteJson(route('studio.clearGuestData'))->assertNoContent();
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('activePlan', null));
});

it('prunes expired session files on guest traffic without deleting recent sessions', function (): void {
    $this->withoutVite();
    $path = storage_path('framework/testing/sessions-'.bin2hex(random_bytes(6)));
    mkdir($path, 0700, true);
    try {
        config(['session.driver' => 'file', 'session.files' => $path, 'session.lifetime' => 120, 'session.lottery' => [0, 100]]);
        app('session')->forgetDrivers();
        touch($path.'/old', time() - 7300);
        touch($path.'/recent', time() - 600);
        $this->get(route('home'))->assertOk();
        expect(is_file($path.'/old'))->toBeFalse()->and(is_file($path.'/recent'))->toBeTrue();
        touch($path.'/later', time() - 7300);
        $this->get(route('home'))->assertOk();
        expect(is_file($path.'/later'))->toBeTrue();
        $this->travel(16)->minutes();
        $this->get(route('home'))->assertOk();
        expect(is_file($path.'/later'))->toBeFalse();
    } finally {
        File::deleteDirectory($path);
    }
});
