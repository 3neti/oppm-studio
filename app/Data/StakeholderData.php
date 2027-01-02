<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

class StakeholderData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
        public string|Optional $role = new Optional,
        public array|Optional $capacity = new Optional,
    ) {}
}
