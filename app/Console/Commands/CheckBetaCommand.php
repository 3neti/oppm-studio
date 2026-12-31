<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CheckBetaCommand extends Command
{
    protected $signature = 'oppm:check-beta';

    protected $description = 'Check effective settings for the single-instance public beta without changing them';

    public function handle(): int
    {
        $checks = [
            'Production environment' => app()->isProduction(),
            'Public HTTPS address' => rtrim((string) config('app.url'), '/') === 'https://oppm-studio.3neti.com',
            'Application name' => config('app.name') === 'OPPM Studio',
            'Operator' => config('app.privacy_operator') === '3neti R&D OPC',
            'Privacy and feedback mailbox' => config('app.privacy_email') === 'lester@3neti.com',
            'Debug disabled' => config('app.debug') === false,
            'Encryption key configured' => filled(config('app.key')),
            'Private session cookie' => config('session.secure') && config('session.http_only')
                && config('session.same_site') === 'lax' && ! config('session.domain'),
            'Production cookie name' => config('session.cookie') === 'oppm_studio_beta_session',
            'Encrypted two-hour file sessions' => config('session.driver') === 'file'
                && config('session.encrypt') && (int) config('session.lifetime') === 120,
            'File cache and synchronous queue' => config('cache.default') === 'file' && config('queue.default') === 'sync',
        ];

        foreach ($checks as $label => $passed) {
            $this->line(($passed ? 'PASS ' : 'CHECK ').$label);
        }
        $this->comment('Separately verify key isolation, TLS, access controls, recovery, retention and the feedback mailbox.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
