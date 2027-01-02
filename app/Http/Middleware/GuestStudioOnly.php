<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class GuestStudioOnly
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('local', 'testing')) {
            abort_unless($request->routeIs('home', 'article', 'publications', 'publication', 'rehearsal', 'videoActivity', 'examples.download', 'studio', 'studio.*'), 404);
        }

        if ($request->routeIs('home', 'studio') && (! app()->environment('local') || $request->isSecure())) {
            Inertia::encryptHistory();
        }

        $response = $next($request);
        if ($request->hasSession()) {
            $handler = $request->session()->getHandler();
            if ($handler instanceof FileSessionHandler && Cache::add('guest-session-cleanup', true, now()->addMinutes(15))) {
                $handler->gc((int) config('session.lifetime') * 60);
            }
        }

        if ($request->routeIs('home', 'myProjects')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
