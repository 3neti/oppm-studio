<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class DashboardItemData extends Data
{
    public function __construct(
        public string $label,
        public ?string $target = null,
        public ?string $current = null,
    ) {}
}
