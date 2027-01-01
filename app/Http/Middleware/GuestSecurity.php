<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GuestSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $nonce = base64_encode(random_bytes(18));
        $request->attributes->set('scriptNonce', $nonce);
        $limit = match ($request->path()) {
            'studio/yaml', 'studio/draft/restore', 'studio/draft/pdf' => 2097152,
            'studio/pdf/branded', 'studio/book/branded' => 540672,
            default => 262144,
        };

        if ((int) $request->server('CONTENT_LENGTH') > $limit || strlen($request->getContent()) > $limit) {
            $response = response()->json(['message' => 'Request too large. Reduce the plan size.'], 413);
        } else {
            $response = $next($request);
        }

        if (! app()->environment('local')) {
            $frames = $request->is('studio') ? 'frame-src blob:; ' : '';
            $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; object-src 'none'; {$frames}frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->is('studio', 'studio/*') || $response->getStatusCode() >= 400) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        if (app()->environment('staging') && $request->routeIs('studio.importYaml', 'studio.pdf', 'studio.blankPdf', 'studio.savedPdf')) {
            $response->headers->set('Server-Timing', sprintf('app;dur=%.1f, php;desc="%d peak bytes"', (hrtime(true) - $started) / 1e6, memory_get_peak_usage(true)));
        }

        return $response;
    }
}
