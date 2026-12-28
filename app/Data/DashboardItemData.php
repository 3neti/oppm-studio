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

    public static function amount(?string $value): float
    {
        if (! preg_match('/[0-9][0-9,]*(?:\.[0-9]+)?/', $value ?? '', $matches)) {
            return 0;
        }

        return (float) str_replace(',', '', $matches[0]);
    }
}
