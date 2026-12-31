<?php

use App\Services\WorkPlanRenderer;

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
