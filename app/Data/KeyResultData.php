<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class KeyResultData extends Data
{
    public function __construct(
        public string $id,
        public string $short_label,
        public string $target,
        public ?string $label = null,
        public ?string $title = null,
    ) {}

    public function displayLabel(): string
    {
        return $this->label ?? $this->short_label;
    }
}
