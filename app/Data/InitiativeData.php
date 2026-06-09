<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class InitiativeData extends Data
{
    public function __construct(
        public string $title,
        public int $start_month,
        public int $end_month,
        public array $key_results = [],
        public array $raci = [],
    ) {}
}
