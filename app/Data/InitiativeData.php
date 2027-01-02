<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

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
        public int|Optional $estimated_hours = new Optional,
    ) {}

    /** @param list<int> $periods */
    public function recordAccomplishments(array $periods): void
    {
        $this->completed_months = $periods;
        $this->completed_key_results = ! $this->on_hold && $this->allPeriodsComplete() ? $this->key_results : [];
    }

    private function allPeriodsComplete(): bool
    {
        return array_diff(range($this->start_month, $this->end_month), $this->completed_months) === [];
    }

    public function status(): string
    {
        if ($this->on_hold) {
            return 'on_hold';
        }
        if (! $this->completed_months && ! $this->completed_key_results) {
            return 'not_started';
        }

        return $this->allPeriodsComplete()
            && array_diff($this->key_results, $this->completed_key_results) === []
            ? 'complete' : 'in_progress';
    }
}
