<?php

namespace App\Data;

use Illuminate\Support\Arr;

class OppmData
{
    public function __construct(
        public array $raw,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function header(): array
    {
        return Arr::get($this->raw, 'header', []);
    }

    public function project(): string
    {
        return Arr::get($this->raw, 'header.project', 'Untitled OPPM');
    }

    public function subtitle(): string
    {
        return Arr::get($this->raw, 'header.subtitle', '');
    }

    public function wig(): string
    {
        return Arr::get($this->raw, 'header.wig.text', '');
    }

    public function keyResults(): array
    {
        return Arr::get($this->raw, 'key_results', []);
    }

    public function stakeholders(): array
    {
        return Arr::get($this->raw, 'stakeholders', []);
    }

    public function timeline(): array
    {
        return Arr::get($this->raw, 'timeline', []);
    }

    public function initiatives(): array
    {
        return Arr::get($this->raw, 'initiatives', []);
    }

    public function risks(): array
    {
        return Arr::get($this->raw, 'risks', []);
    }

    public function triangle(): array
    {
        return Arr::get($this->raw, 'investment_thesis.triangle', []);
    }

    public function dashboard(): array
    {
        return Arr::get($this->raw, 'dashboard', []);
    }
}
