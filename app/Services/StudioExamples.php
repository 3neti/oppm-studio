<?php

namespace App\Services;

use App\Data\OppmData;
use App\Data\TimelineData;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;

class StudioExamples
{
    public const REVIEWS = ['orders-14' => 14, 'orders-21' => 21];

    private const FILES = [
        'orders' => 'first_100_orders_day_1',
        'website' => 'website_launch',
        'event' => 'event_planning',
        'product' => 'product_launch',
        'wedding' => 'wedding_planning',
        'library' => 'studio_example',
        'rad' => 'rad_tdd',
        'cicd' => 'web_cicd',
        'pagibig' => 'pagibig_home',
    ];

    private const RISK_TITLES = [
        'website' => ['A' => 'Product photos may arrive late', 'B' => 'Mobile checkout may load slowly'],
        'event' => ['A' => 'Opening speaker may be unavailable', 'B' => 'Volunteer shifts may lack coverage'],
        'product' => ['A' => 'Calendar sync may fail on older phones', 'B' => 'Invitations may land in spam folders'],
        'wedding' => ['A' => 'Shuttle booking may be delayed'],
        'library' => ['A' => 'Weekend shifts may lack coverage'],
    ];

    public function __construct(private StudioPlanSchema $schema, private StudioPlanBuilder $builder) {}

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys(self::FILES);
    }

    public function executionSnapshot(array $draft): ?string
    {
        $snapshot = match ($draft['source']['header']['date'] ?? null) {
            'Day 1 of 30' => 'orders',
            'Day 14 of 30' => 'orders-14',
            'Day 21 of 30' => 'orders-21',
            default => null,
        };

        return $snapshot !== null && $draft === $this->draft($snapshot) ? $snapshot : null;
    }

    public function yaml(string $example): string
    {
        if (isset(self::REVIEWS[$example])) {
            return file_get_contents(resource_path('oppm/first_100_orders_day_'.self::REVIEWS[$example].'.yaml'));
        }
        abort_unless(isset(self::FILES[$example]), 404);

        return file_get_contents(resource_path('oppm/'.self::FILES[$example].'.yaml'));
    }

    /** @return array<string,mixed> */
    public function draft(string $example): array
    {
        return $this->schema->draft(Yaml::parse($this->yaml($example)));
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function schedule(string $example, array $input): array
    {
        $example = self::projectKey($example);
        $root = Yaml::parse($this->yaml($example))['oppm'];
        if (! isset($input['start_date'])) {
            return $root;
        }
        $weekdays = (bool) ($input['exclude_weekends'] ?? false);
        $end = CarbonImmutable::parse($input['end_date']);
        $start = CarbonImmutable::parse($input['start_date']);
        if ($weekdays) {
            $start = $start->isWeekend() ? $start->nextWeekday() : $start;
            $end = $end->isWeekend() ? $end->previousWeekday() : $end;
        }
        $months = ($end->year - $start->year) * 12 + $end->month - $start->month + 1;
        if ($start > $end || $months > OppmYamlLoader::MAX_PERIODS) {
            throw ValidationException::withMessages(['end_date' => 'Include scheduled days within 36 calendar months.']);
        }
        $days = 1 + (int) ($weekdays ? $start->diffInWeekdays($end) : $start->diffInDays($end));
        $requested = $input['period_days'] ?? 1;
        $options = $requested === 'auto' ? [1, 3, 7, 14, TimelineData::MONTHLY] : [(int) $requested];
        foreach ($options as $size) {
            $count = $size === TimelineData::MONTHLY ? $months : (int) ceil($days / TimelineData::stride($size, $weekdays));
            if ($count <= 24) {
                break;
            }
        }
        if ($count > OppmYamlLoader::MAX_PERIODS) {
            throw ValidationException::withMessages(['end_date' => 'Use Auto or shorten the range to fit 36 columns.']);
        }
        $original = $root['timeline']['periods'];
        $bands = $root['timeline']['stage_bands'] ?? [];
        $minimum = max(1, count($bands));
        if ($count < $minimum) {
            throw ValidationException::withMessages(['end_date' => "Include at least $minimum columns for this project's milestones. Choose shorter periods or extend the dates."]);
        }

        // Anchor the first and last days. All other dates use the same proportional position.
        $map = fn (int $day): int => 1 + (int) round(($day - 1) * ($count - 1) / max(1, $original - 1));
        foreach ($root['initiatives'] as $index => $task) {
            $root['initiatives'][$index]['start'] = $map($task['start']);
            $root['initiatives'][$index]['end'] = $map($task['end']);
        }
        foreach ($root['risks'] as $index => $risk) {
            if (isset($risk['review_day'])) {
                $root['risks'][$index]['review_day'] = $map($risk['review_day']);
            }
        }
        $previous = 0;
        foreach ($bands as $index => $band) {
            $latest = $count - count($bands) + $index + 1;
            $previous = min($latest, max($previous + 1, $map($band['start'])));
            $bands[$index]['start'] = $bands[$index]['end'] = $previous;
        }
        $root['timeline'] = ['unit' => 'day', 'relative' => false, 'periods' => $count, 'stage_bands' => $bands, 'start_date' => $start->toDateString(), 'period_days' => $size, 'end_date' => $end->toDateString(), 'exclude_weekends' => $weekdays];

        return $root;
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function personalize(string $example, array $input): array
    {
        $root = $this->schedule($example, $input);
        $root['header'] = [
            'project' => $input['project'],
            'project_leader' => $input['leader'],
            'date' => 'Day 1 of '.$root['timeline']['periods'],
            'wig' => ['text' => $input['objective']],
        ];
        if (isset($input['budget'])) {
            $root['dashboard'][] = ['label' => 'Budget spent', 'currency_code' => $input['currency_code'] ?? 'USD', 'currency' => true, 'current' => 0, 'target' => (int) $input['budget']];
        }
        unset($root['summary']);
        if (self::projectKey($example) === 'orders') {
            $root['key_results'][0]['target'] = 'Complete 8 launch tasks';
            $root['key_results'][3]['target'] = '100 paid orders';
            $root['stakeholders'][0]['name'] = 'Lead';
            $root['stakeholders'][1]['name'] = 'Sales';
            $root['stakeholders'][2]['name'] = 'Store';
            $root['stakeholders'][3]['name'] = 'Growth';
            $root['risks'][0]['target_or_threshold'] = 'Check same-day replies at the first review.';
            $root['risks'][1]['target_or_threshold'] = 'Check failed payments before each review.';
            $root['risks'][2]['target_or_threshold'] = 'Check for 40 paid orders at the first review.';
        }
        foreach ($root['initiatives'] as $index => $task) {
            unset($root['initiatives'][$index]['completed_periods'], $root['initiatives'][$index]['on_hold']);
        }
        foreach ($root['dashboard'] as $index => $metric) {
            $root['dashboard'][$index]['current'] = 0;
        }
        foreach ($root['risks'] as $index => $risk) {
            $root['risks'][$index]['status'] = 'pending';
            $root['risks'][$index]['title'] = self::RISK_TITLES[$example][$risk['id']] ?? $risk['title'];
        }

        return $this->schema->draft(['oppm' => $root]);
    }

    public static function projectKey(string $example): string
    {
        return isset(self::REVIEWS[$example]) ? 'orders' : $example;
    }

    public function plan(string $example): OppmData
    {
        $draft = $this->draft($example);

        return $this->builder->renderDraft($this->schema->baseline($draft['source']), $draft);
    }
}
