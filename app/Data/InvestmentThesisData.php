<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class InvestmentThesisData extends Data
{
    public function __construct(
        public TriangleData $triangle,
    ) {}
}
