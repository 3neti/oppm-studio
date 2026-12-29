<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

class TimelineData extends Data
{
    public function __construct(
        public int $horizon_months,

        #[DataCollectionOf(StageBandData::class)]
        public DataCollection $stage_bands,
        public ?string $start_date = null,
        public string $unit = 'month',
    ) {}

    public function periodLabel(int $period): string
    {
        if ($this->unit === 'month') {
            return 'Month '.$period;
        }

        return $this->start_date === null ? 'Day '.$period : $this->dateFor($period)->format('j M');
    }

    public function dateFor(int $period, bool $end = false): CarbonImmutable
    {
        $start = CarbonImmutable::parse($this->start_date);

        return match ($this->unit) {
            'day' => $start->addDays($period - 1),
            'week' => $start->addWeeks($period - 1)->addDays($end ? 6 : 0),
            'month' => $end ? $start->startOfMonth()->addMonths($period - 1)->endOfMonth() : $start->startOfMonth()->addMonths($period - 1),
        };
    }
}
