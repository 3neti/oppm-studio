<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ActivityArchive
{
    private const TABLE = 'beta_activity_days';

    public function increment(string $action, ?string $example): void
    {
        if (! in_array($action, [...BetaActivity::ACTIONS, ...BetaActivity::VIDEO_ACTIONS], true)) {
            return;
        }
        $columns = ['count_'.$action];
        $example = $example === null ? null : StudioExamples::projectKey($example);
        if ($action === 'explore' && isset(AdoptionReport::DEMOS[$example])) {
            $columns[] = 'demo_'.$example;
        }
        $updates = [];
        foreach ($columns as $column) {
            $updates[$column] = DB::raw($column.' + 1');
        }
        DB::table(self::TABLE)->upsert(
            ['day' => now('UTC')->toDateString()] + array_fill_keys($columns, 1),
            ['day'], $updates
        );
    }

    public function prune(): void
    {
        DB::table(self::TABLE)->where('day', '<', now('UTC')->startOfMonth()->subMonths(12)->toDateString())->delete();
    }

    /** @return array<string,array<string,int>> */
    public function days(int $window = 0): array
    {
        $today = now('UTC');
        $start = $window ? $today->copy()->subDays($window - 1) : $today->copy()->startOfMonth()->subMonths(12);
        $records = DB::table(self::TABLE)->whereBetween('day', [$start->toDateString(), $today->toDateString()])->orderByDesc('day')->get();
        $result = [];
        foreach ($records as $record) {
            $counts = [];
            foreach (BetaActivity::ACTIONS as $action) {
                $counts[$action] = (int) $record->{'count_'.$action};
            }
            foreach (BetaActivity::VIDEO_ACTIONS as $action) {
                if (($record->{'count_'.$action} ?? 0) > 0) {
                    $counts[$action] = (int) $record->{'count_'.$action};
                }
            }
            foreach (array_keys(AdoptionReport::DEMOS) as $key) {
                if ($record->{'demo_'.$key} > 0) {
                    $counts['demo:'.$key] = (int) $record->{'demo_'.$key};
                }
            }
            $result[$record->day] = $counts;
        }

        return $result;
    }
}
