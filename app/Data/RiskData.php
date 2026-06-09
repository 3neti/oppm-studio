<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class RiskData extends Data
{
    public function __construct(
        public string $id,
        public string $title,
    ) {}
}
