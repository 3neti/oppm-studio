<?php

namespace App\Services;

use App\Http\Middleware\RequireStudioPlan;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LocalProjects
{
    public static function available(Request $request): bool
    {
        return app()->environment('local')
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && $request->getHost() === parse_url(config('app.url'), PHP_URL_HOST)
            && ! $request->headers->has('Forwarded') && ! $request->headers->has('X-Forwarded-For');
    }

    /** @return array<string,array{title:string,description:string,yaml:string,pdf?:string}> */
    public function catalog(Request $request): array
    {
        abort_unless(self::available($request), 404);
        $file = Storage::disk('local')->get('projects/catalog.enc');
        if (! $file) {
            return [];
        }
        try {
            return json_decode(Crypt::decryptString($file), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(503, 'The local project library could not be opened.');
        }
    }

    /** @return array{target:string,title:string,direction:string,row:int,task:string}|null */
    public function relationship(Request $request, StudioYaml $yaml): ?array
    {
        $key = $request->session()->get(self::ACTIVE.'.key');
        if (! in_array($key, ['fastrac', 'task7'], true) || ! self::available($request)) {
            return null;
        }

        $catalog = $this->catalog($request);
        if (! isset($catalog['fastrac'], $catalog['task7'])) {
            return null;
        }

        $parent = $key === 'fastrac';
        $target = $parent ? 'task7' : 'fastrac';
        $draft = $parent ? $request->session()->get(RequireStudioPlan::DRAFT) :
            ($this->saved('fastrac')['draft'] ?? $yaml->import($catalog['fastrac']['yaml']));
        $tasks = $draft['source']['initiatives'] ?? [];
        $taskKey = 6;
        $index = array_search($taskKey, $draft['order'] ?? array_keys($tasks), true);
        if ($index === false || ! isset($tasks[$taskKey])) {
            return null;
        }

        return [
            'target' => $target, 'title' => $catalog[$target]['title'],
            'direction' => $parent ? 'child' : 'parent', 'row' => $index + 1,
            'task' => $draft[$taskKey]['plan']['title'] ?? $tasks[$taskKey]['title'],
        ];
    }

    public const ACTIVE = 'studio.localProject';

    /** @return array{version:string,savedAt:string,draft:array,undo:array,redo:array}|null */
    public function saved(string $key): ?array
    {
        $path = $this->path($key);
        if (! is_file($path)) {
            return null;
        }
        try {
            $state = json_decode(Crypt::decryptString(file_get_contents($path)), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(503, 'Cannot read the saved project. The existing file has been preserved.');
        }
        abort_unless(($state['key'] ?? null) === $key && ! empty($state['draft']['source']) && isset($state['version'],$state['savedAt'],$state['undo'],$state['redo']), 503);

        return $state;
    }

    private function path(string $key): string
    {
        abort_unless(ctype_alnum($key), 404);

        return Storage::disk('local')->path("projects/$key.working.enc");
    }

    /** @param array{key:string,version:string,savedAt:?string} $active
     * @param  array{draft:array,undo:array,redo:array}  $changes
     * @return array{key:string,version:string,savedAt:string}|null
     */
    public function save(array $active, array $changes): ?array
    {
        $key = $active['key'];
        $path = $this->path($key);
        $lock = fopen($path.'.lock', 'c');
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock project.');
            }
            clearstatcache(true, $path);
            if (($this->saved($key)['version'] ?? 'initial') !== $active['version']) {
                return null;
            }
            $meta = ['key' => $key, 'version' => (string) Str::uuid(), 'savedAt' => now()->toIso8601String()];
            $encoded = Crypt::encryptString(json_encode($meta + $changes, JSON_THROW_ON_ERROR));
            $temp = tempnam(dirname($path), 'saving-');
            if (! $temp || file_put_contents($temp, $encoded) !== strlen($encoded) || ! rename($temp, $path)) {
                throw new \RuntimeException('Unable to save local project.');
            }

            return $meta;
        } finally {
            if (! empty($temp) && is_file($temp)) {
                unlink($temp);
            }
            fclose($lock);
        }
    }
}
