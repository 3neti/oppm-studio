<?php

namespace App\Data;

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
    ) {}
}
