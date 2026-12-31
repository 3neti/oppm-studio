<?php

namespace App\Services;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;

class BetaActivity
{
    public function __construct(private ActivityArchive $archive) {}

    public const VIDEO_ACTIONS = ['executive_start', 'executive_finish', 'walkthrough_start', 'walkthrough_finish'];

    public const PUBLICATIONS = ['white-paper' => 'white_paper', 'execution-map' => 'execution_map', 'worksheet' => 'worksheet'];

    public const EXTRA_ACTIONS = [...self::VIDEO_ACTIONS, 'white_paper', 'execution_map', 'worksheet'];

    public const ACTIONS = ['visit', 'explore', 'create', 'export', 'resume'];

    public function count(Session $session, string $action, ?string $example = null): void
    {
        $today = now('UTC')->startOfDay();
        $day = $today->toDateString();
        $flag = 'betaActivity.'.$action;
        if (! in_array($action, [...self::ACTIONS, ...self::EXTRA_ACTIONS], true) || $session->get($flag) === $day) {
            return;
        }
        $this->archive->increment($action, $example);
        $session->put($flag, $day);
        Cache::remember('analytics-pruned:'.$day, 86400, function (): bool {
            $this->archive->prune();

            return true;
        });
    }

    /** @return array<string, array<string, int>|null> */
    public function week(): array
    {
        $today = now('UTC')->startOfDay();
        $week = [];
        $records = $this->archive->days(7);
        foreach (range(0, 6) as $offset) {
            $day = $today->copy()->subDays($offset)->toDateString();
            $week[$day] = $records[$day] ?? null;
        }

        return $week;
    }
}
