<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class InitiativeData extends Data
{
    /**
     * @param  list<string>  $completed_key_results
     * @param  list<int>  $completed_months
     */
    public function __construct(
        public string $title,
        public int $start_month,
        public int $end_month,
        public array $key_results = [],
        public array $raci = [],
        public array $completed_key_results = [],
        public array $completed_months = [],
        public ?int $id = null,
    ) {}
}
