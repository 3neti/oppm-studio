<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class TriangleSectionData extends Data
{
    public function __construct(
        public string $label,
        public string $text,
    ) {}
}
