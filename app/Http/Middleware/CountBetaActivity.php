<?php

namespace App\Http\Middleware;

use App\Services\BetaActivity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CountBetaActivity
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->getHost() !== 'oppm-studio.3neti.com' || $request->isMethod('HEAD')
            || $request->hasHeader('X-Studio-Probe') || $request->hasHeader('X-Inertia-Partial-Data')
            || $request->header('DNT') === '1' || $request->header('Sec-GPC') === '1'
            || str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')) {
            return $response;
        }

        try {
            $action = $this->action($request, $response);
            if ($action !== null) {
                app(BetaActivity::class)->count($request->session(), $action, $request->route('example'));
            }
        } catch (Throwable) {
            // Unavailable counters must never interrupt a guest response.
        }

        return $response;
    }

    private function action(Request $request, Response $response): ?string
    {
        if ($response->getStatusCode() === 204 && $request->routeIs('videoActivity')) {
            return $request->route('event');
        }

        if ($response->isOk()) {
            return match (true) {
                $request->routeIs('publication') && str_starts_with($response->headers->get('Content-Disposition', ''), 'attachment') => BetaActivity::PUBLICATIONS[$request->route('document')],
                $request->routeIs('home') => 'visit',
                $request->routeIs('studio') && $request->header('X-Studio-Continue') === '1' => 'resume',
                $request->routeIs('studio.pdf', 'studio.savedPdf', 'studio.blankPdf', 'examples.download')
                    && $response->headers->get('Content-Type') === 'application/pdf'
                    && str_starts_with($response->headers->get('Content-Disposition', ''), 'attachment') => 'export',
                default => null,
            };
        }
        if (! $response->isRedirect(route('studio')) || in_array('errors', $request->session()->get('_flash.new', []), true)) {
            return null;
        }

        return match (true) {
            $request->routeIs('studio.restoreDraft') => 'resume',
            $request->routeIs('studio.createPlan') => 'create',
            $request->routeIs('studio.startExample') && ! $request->boolean('blank') => $request->input('mode') === 'mine' ? 'create' : 'explore',
            default => null,
        };
    }
}
