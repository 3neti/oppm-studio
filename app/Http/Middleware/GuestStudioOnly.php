<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
            abort_unless($request->routeIs('home', 'examples.download', 'studio', 'studio.*'), 404);
        }

        $response = $next($request);
        if ($request->routeIs('home')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
