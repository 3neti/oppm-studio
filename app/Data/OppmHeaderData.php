<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class OppmHeaderData extends Data
{
    public function __construct(
        public string $project,
        public string $subtitle,
        public WigData $wig,
        public ?string $project_leader = null,
        public ?string $project_leader_role = null,
        public ?string $date = null,
    ) {}
}
