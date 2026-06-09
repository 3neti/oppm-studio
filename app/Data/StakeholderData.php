<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class StakeholderData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
    ) {}
}
