<?php

namespace App\Services;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;

class BetaActivity
{
    public const ACTIONS = ['visit', 'explore', 'create', 'export', 'resume'];

    public function count(Session $session, string $action, ?string $example = null): void
    {
        $today = now('UTC')->startOfDay();
        $day = $today->toDateString();
        $flag = 'betaActivity.'.$action;
        if (! in_array($action, self::ACTIONS, true) || $session->get($flag) === $day) {
            return;
        }
        $key = 'beta-activity:'.$day;
        $saved = Cache::lock($key.':lock', 5)->get(function () use ($key, $today, $action, $example): bool {
            $counts = Cache::get($key, array_fill_keys(self::ACTIONS, 0));
            $counts[$action]++;
            if ($action === 'explore' && isset(AdoptionReport::DEMOS[$example])) {
                $field = 'demo:'.$example;
                $counts[$field] = ($counts[$field] ?? 0) + 1;
            }

            return Cache::put($key, $counts, $today->copy()->addDays(7));
        });
        if ($saved) {
            $session->put($flag, $day);
        }
    }

    /** @return array<string, array<string, int>|null> */
    public function week(): array
    {
        $today = now('UTC')->startOfDay();
        $week = [];
        foreach (range(0, 6) as $offset) {
            $day = $today->copy()->subDays($offset)->toDateString();
            $week[$day] = Cache::get('beta-activity:'.$day);
        }

        return $week;
    }
}
