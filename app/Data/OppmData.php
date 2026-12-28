<?php

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

class OppmData extends Data
{
    public function __construct(
        public OppmHeaderData $header,
        public TimelineData $timeline,

        #[DataCollectionOf(KeyResultData::class)]
        public DataCollection $key_results,

        #[DataCollectionOf(StakeholderData::class)]
        public DataCollection $stakeholders,

        #[DataCollectionOf(InitiativeData::class)]
        public DataCollection $initiatives,

        #[DataCollectionOf(RiskData::class)]
        public DataCollection $risks,

        public InvestmentThesisData $investment_thesis,

        #[DataCollectionOf(DashboardItemData::class)]
        public DataCollection $dashboard,
        public ?string $one_sentence_story = null,
        public bool $progress_forecast = false,
    ) {}

    public function header(): array
    {
        return $this->header->toArray();
    }

    public function project(): string
    {
        return $this->header->project;
    }

    public function subtitle(): string
    {
        return $this->header->subtitle;
    }

    public function wig(): string
    {
        return $this->header->wig->text;
    }

    public function keyResults(): array
    {
        return $this->key_results->toArray();
    }

    public function stakeholders(): array
    {
        return $this->stakeholders->toArray();
    }

    public function initiatives(): array
    {
        return $this->initiatives->toArray();
    }

    public function risks(): array
    {
        return $this->risks->toArray();
    }

    public function timeline(): array
    {
        return $this->timeline->toArray();
    }

    public function triangle(): array
    {
        return $this->investment_thesis->triangle->toArray();
    }

    public function dashboard(): array
    {
        return $this->dashboard->toArray();
    }
}
