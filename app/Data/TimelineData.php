<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

class TimelineData extends Data
{
    // Calendar months have variable lengths. This identifier is never a fixed stride.
    public const MONTHLY = 31;

    public function __construct(
        public int $horizon_months,

        #[DataCollectionOf(StageBandData::class)]
        public DataCollection $stage_bands,
        public ?string $start_date = null,
        public string $unit = 'month',
        public bool $exclude_weekends = false,
        public int $period_days = 1,
        public ?string $end_date = null,
    ) {}

    public function periodLabel(int $period, bool $end = false): string
    {
        if ($this->unit === 'month') {
            return 'Month '.$period;
        }

        if ($end && $this->period_days === self::MONTHLY) {
            return $this->dateFor($period, true)->format('M y');
        }

        return $this->start_date === null ? 'Day '.$period : $this->dateFor($period, $end && $this->period_days > 1)->format('j M');
    }

    public static function stride(int $days, bool $weekdays): int
    {
        return $weekdays && $days % 7 === 0 ? intdiv($days, 7) * 5 : $days;
    }

    public function dateFor(int $period, bool $end = false): CarbonImmutable
    {
        $start = CarbonImmutable::parse($this->start_date);

        if ($this->unit === 'day') {
            if ($this->period_days === self::MONTHLY) {
                $month = $start->startOfMonth()->addMonths($period - 1);
                $date = $end ? $month->endOfMonth()->startOfDay() : $month->max($start);
                if ($end && $this->end_date && $this->end_date >= $month->toDateString()) {
                    $date = $date->min($this->end_date);
                }
                if ($this->exclude_weekends && $date->isWeekend()) {
                    return $end ? $date->previousWeekday() : $date->nextWeekday();
                }

                return $date;
            }
            $stride = self::stride($this->period_days, $this->exclude_weekends);
            $offset = ($period - 1) * $stride;
            $advance = fn (int $days): CarbonImmutable => $this->exclude_weekends ? $start->addWeekdays($days) : $start->addDays($days);
            $first = $advance($offset);
            if (! $end || $stride === 1) {
                return $first;
            }
            $last = $advance($offset + $stride - 1);

            return $this->end_date && $this->end_date >= $first->toDateString() ? $last->min($this->end_date) : $last;
        }

        return match ($this->unit) {
            'week' => $start->addWeeks($period - 1)->addDays($end ? 6 : 0),
            'month' => $end ? $start->startOfMonth()->addMonths($period - 1)->endOfMonth() : $start->startOfMonth()->addMonths($period - 1),
        };
    }
}
