<?php

use App\Providers\AppServiceProvider;
use App\Services\StudioYaml;
use Illuminate\Validation\ValidationException;

it('protects normal responses and errors and rotates the inline script nonce', function (): void {
    $this->withoutVite();
    $page = $this->get('https://localhost/')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $policy = $page->headers->get('Content-Security-Policy');
    expect($policy)->not->toContain('frame-src blob:');
    expect($this->get('/studio')->headers->get('Content-Security-Policy'))->toContain("object-src 'none'; frame-src blob:; frame-ancestors 'none'");
    preg_match("/'nonce-([^']+)'/", $policy, $matches);
    $page->assertSee('nonce="'.$matches[1].'"', false);
    $error = $this->get('/unknown')->assertNotFound();
    expect($error->headers->get('Content-Security-Policy'))->not->toBe($policy);
    foreach ([$page, $error] as $response) {
        $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Permissions-Policy')->assertHeader('Referrer-Policy', 'no-referrer');
    }
});

it('bounds request bodies before handling edits and imports', function (): void {
    $this->patchJson('/studio/header', ['name' => str_repeat('a', 262144)])->assertStatus(413)->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson('/studio/yaml', ['yaml' => str_repeat('a', 2097152)])->assertStatus(413);
});

it('bounds YAML bytes and lines before parsing', function (): void {
    foreach ([str_repeat('é', 524289), str_repeat("\r", 12000)] as $input) {
        expect(fn () => app(StudioYaml::class)->import($input))->toThrow(ValidationException::class, 'Choose YAML');
    }
});

it('throttles imports independently and allows cleanup and recovery', function (): void {
    for ($i = 0; $i < 10; $i++) {
        $this->post('/studio/yaml', ['yaml' => 'invalid'])->assertSessionHasErrors('yaml');
    }
    $this->post('/studio/yaml')->assertTooManyRequests()->assertHeader('Retry-After')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get('/studio/blank.pdf')->assertOk()->assertHeaderMissing('Server-Timing');
    $this->delete('/studio/guest-data')->assertNoContent();
    $this->travel(61)->seconds();
    $this->post('/studio/yaml')->assertSessionHasErrors('yaml');
});

it('enforces deployed defaults even with permissive configuration', function (): void {
    app()->instance('env', 'production');
    config(['app.debug' => true, 'session.secure' => false, 'session.encrypt' => false]);
    (new AppServiceProvider(app()))->register();
    expect(config('app.debug'))->toBeFalse()->and(config('session.secure'))->toBeTrue()
        ->and(config('session.encrypt'))->toBeTrue()->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
    $this->get('/studio/blank.pdf')->assertOk()->assertHeaderMissing('Server-Timing');
});

it('separates draft restore attempts from normal editing and reports staging usage', function (): void {
    for ($i = 0; $i < 10; $i++) {
        $this->post('/studio/draft/restore')->assertSessionHasErrors('snapshot');
    }
    $this->post('/studio/draft/restore')->assertTooManyRequests();
    $this->post('/studio/examples/website')->assertRedirect()->assertHeader('X-RateLimit-Limit', '180');
    app()->instance('env', 'staging');
    $this->get('/studio/blank.pdf')->assertOk()->assertHeader('Server-Timing')->assertHeader('X-RateLimit-Limit', '30');
});
