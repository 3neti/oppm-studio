<?php

namespace App\Http\Middleware;

use App\Services\LocalProjects;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SaveLocalProject
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $active = session(LocalProjects::ACTIVE);
        if (! $active && ! LocalProjects::available($request)) {
            return $next($request);
        }
        if ($active) {
            abort_unless(LocalProjects::available($request), 404);
        }
        if ($request->isMethodSafe() || $request->routeIs('studio.startExample', 'studio.createPlan', 'studio.importYaml', 'studio.restoreDraft', 'studio.savedPdf', 'studio.previewPlan', 'studio.previewUpdate')) {
            return $next($request);
        }
        if ($request->header('X-Studio-Project') !== ($active ? $active['key'].':'.$active['version'] : null)) {
            return $this->conflict();
        }
        if (! $active) {
            return $next($request);
        }
        $before = $this->state();
        $response = $next($request);
        $after = $this->state();
        if ($response->isRedirect() && $before !== $after) {
            try {
                $meta = app(LocalProjects::class)->save($active, $after);
            } catch (\Throwable $e) {
                report($e);
                $this->restore($before);

                return to_route('myProjects')->with('saveError', 'The last change could not be saved. Check local storage and reopen the project.');
            }
            if (! $meta) {
                $this->restore($before);

                return $this->conflict();
            }
            session()->put(LocalProjects::ACTIVE, $meta);
        }

        return $response;
    }

    private function conflict(): Response
    {
        return to_route('myProjects')->with('saveError', 'Another window changed or switched projects. Your last edit was not saved. Reopen the latest copy below.');
    }

    /** @return array{draft:array,undo:array,redo:array} */
    private function state(): array
    {
        $path = RequireStudioPlan::DRAFT;

        return ['draft' => session($path, []), 'undo' => session($path.'_undo', []), 'redo' => session($path.'_redo', [])];
    }

    /** @param array{draft:array,undo:array,redo:array} $state */
    private function restore(array $state): void
    {
        $path = RequireStudioPlan::DRAFT;
        session()->put([$path => $state['draft'], $path.'_undo' => $state['undo'], $path.'_redo' => $state['redo']]);
    }
}
