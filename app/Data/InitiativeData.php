<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class InitiativeData extends Data
{
    /**
     * @param  list<string>  $completed_key_results
     * @param  list<string>  $tor_references
     * @param  list<int>  $completed_months
     */
    public function __construct(
        public string $title,
        public int $start_month,
        public int $end_month,
        public array $key_results = [],
        public array $raci = [],
        public array $completed_key_results = [],
        public array $completed_months = [],
        public ?int $id = null,
        public bool $on_hold = false,
        public array $tor_references = [],
    ) {}

    public function status(): string
    {
        if ($this->on_hold) {
            return 'on_hold';
        }
        if (! $this->completed_months && ! $this->completed_key_results) {
            return 'not_started';
        }

        return array_diff(range($this->start_month, $this->end_month), $this->completed_months) === []
            && array_diff($this->key_results, $this->completed_key_results) === []
            ? 'complete' : 'in_progress';
    }
}
