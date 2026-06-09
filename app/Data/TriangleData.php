<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class TriangleData extends Data
{
    public function __construct(
        public TriangleSectionData $top,
        public TriangleSectionData $middle,
        public TriangleSectionData $bottom,
    ) {}
}
