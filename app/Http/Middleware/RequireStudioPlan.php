<?php

namespace App\Http\Middleware;

use App\Services\StudioYaml;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireStudioPlan
{
    public const DRAFT = 'studio.guest.v1';

    public static function active(): bool
    {
        return ! empty(session(self::DRAFT.'.source'));
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! self::active() && ! StudioYaml::testFixture() && ! $request->routeIs(
            'studio.exampleSchedule', 'studio.startExample', 'studio.previewPlan', 'studio.createPlan',
            'studio.blankPdf', 'studio.importYaml', 'studio.restoreDraft', 'studio.savedPdf'
        )) {
            if ($request->expectsJson() || $request->routeIs('studio.pdf', 'studio.exportYaml', 'studio.previewUpdate')) {
                return response()->json(['message' => 'No active plan. Open an example or restore a saved plan.'], 410);
            }

            return to_route('home')->with('missingPlan', true);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
