<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class StageBandData extends Data
{
    public function __construct(
        public string $label,
        public int $start_month,
        public int $end_month,
    ) {}
}
