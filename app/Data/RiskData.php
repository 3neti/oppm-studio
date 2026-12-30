<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class RiskData extends Data
{
    /**
     * @param  array<string, 'direct'|'indirect'>  $objective_impact
     * @param  array<string, 'R'|'A'|'C'|'I'|'A/R'>  $raci
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $owner = null,
        public ?string $dependency = null,
        public ?string $dependency_role = null,
        public ?string $target_or_threshold = null,
        public array $objective_impact = [],
        public array $raci = [],
        public ?string $review_topic = null,
        public ?int $review_initiative_id = null,
        public string $review_timing = 'end',
        public ?string $status = null,
        public ?int $review_day = null,
        public bool $manual_forecast = false,
    ) {}
}
