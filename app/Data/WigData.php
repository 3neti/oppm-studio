<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class WigData extends Data
{
    public function __construct(
        public string $text,
    ) {}
}
