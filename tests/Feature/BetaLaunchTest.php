<?php

use Dotenv\Dotenv;

it('accepts the reviewed production settings and keeps keys out of the template', function (): void {
    $values = Dotenv::parse(file_get_contents(base_path('.env.production.example')));
    expect($values)->not->toHaveKey('APP_KEY');
    app()->instance('env', $values['APP_ENV']);
    foreach ([
        'app.name' => 'APP_NAME', 'app.url' => 'APP_URL',
        'app.privacy_operator' => 'PRIVACY_OPERATOR', 'app.privacy_email' => 'PRIVACY_EMAIL',
        'session.driver' => 'SESSION_DRIVER', 'session.cookie' => 'SESSION_COOKIE',
        'session.lifetime' => 'SESSION_LIFETIME', 'session.same_site' => 'SESSION_SAME_SITE',
        'cache.default' => 'CACHE_STORE', 'queue.default' => 'QUEUE_CONNECTION',
    ] as $key => $variable) {
        config([$key => $values[$variable]]);
    }
    expect($values['SESSION_DOMAIN'])->toBe('null');
    config(['session.domain' => null]);
    foreach (['app.debug' => 'APP_DEBUG', 'session.secure' => 'SESSION_SECURE_COOKIE', 'session.encrypt' => 'SESSION_ENCRYPT', 'session.http_only' => 'SESSION_HTTP_ONLY'] as $key => $variable) {
        config([$key => filter_var($values[$variable], FILTER_VALIDATE_BOOL)]);
    }
    $this->artisan('oppm:check-beta')->assertSuccessful();
    config(['session.domain' => '.3neti.com']);
    $this->artisan('oppm:check-beta')->expectsOutput('CHECK Private session cookie')->assertFailed();
});

it('rejects a private rehearsal as a production release', function (): void {
    app()->instance('env', 'staging');
    config(['app.privacy_email' => null, 'session.cookie' => 'oppm-studio-session']);
    $this->artisan('oppm:check-beta')
        ->expectsOutput('CHECK Production environment')
        ->expectsOutput('CHECK Privacy and feedback mailbox')
        ->expectsOutput('CHECK Production cookie name')->assertFailed();
});

it('shares the reviewed public contact in both guest views', function (): void {
    $this->withoutVite();
    config(['app.privacy_operator' => '3neti R&D OPC', 'app.privacy_email' => 'lester@3neti.com']);
    $this->post(route('studio.startExample', 'website'))->assertRedirect();
    foreach (['home', 'studio'] as $route) {
        $this->get(route($route))->assertOk()->assertInertia(fn ($page) => $page
            ->where('privacyOperator', '3neti R&D OPC')
            ->where('privacyEmail', 'lester@3neti.com')
            ->where('sessionMinutes', 120));
    }
});
