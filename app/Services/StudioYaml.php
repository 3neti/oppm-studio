<?php

namespace App\Services;

use App\Data\OppmData;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class StudioYaml
{
    public static function testFixture(): ?string
    {
        return app()->runningUnitTests() ? config('studio.test_fixture') : null;
    }

    public static function version(): string
    {
        return self::testFixture() ? 'fixture-v1-'.hash_file('sha256', self::testFixture()) : 'guest-v1';
    }

    /** @param array<int|string, mixed> $changes */
    public function export(OppmData $plan, array $changes): string
    {
        $root = $plan->toArray();
        $execution = $changes['execution'] ?? $changes['source']['execution'] ?? [];
        if ($execution !== []) {
            if (isset($execution['lead_task'], $changes['order'])) {
                $index = array_search($execution['lead_task'] - 1, $changes['order'], true);
                unset($execution['lead_task']);
                if ($index !== false) {
                    $execution['lead_task'] = $index + 1;
                }
            }
            $root['execution'] = $execution;
        }
        $root['timeline']['relative'] = $plan->timeline->start_date === null;
        if ($plan->timeline->period_days === 1) {
            unset($root['timeline']['period_days'], $root['timeline']['end_date']);
        }
        if (! $plan->timeline->exclude_weekends) {
            unset($root['timeline']['exclude_weekends']);
        }
        foreach ($root['initiatives'] as &$task) {
            if (empty($task['tor_references'])) {
                unset($task['tor_references']);
            }
        }
        unset($task);
        foreach ($root['risks'] as &$risk) {
            $risk = array_filter($risk, fn ($value) => $value !== null);
        }
        unset($risk);
        $document = [
            'oppm' => $root,
            'studio' => ['baseline' => self::version(), 'changes' => $changes],
        ];
        $document['signature'] = $this->signature($document);

        return Yaml::dump($document, 15, 2);
    }

    /** @return array<int|string, mixed> */
    public function import(string $yaml): array
    {
        if (strlen($yaml) > 1048576 || substr_count(str_replace(["\r\n", "\r"], "\n", $yaml), "\n") >= 12000) {
            throw ValidationException::withMessages(['yaml' => 'Choose YAML up to 1 MiB and fewer than 12,000 line breaks.']);
        }

        try {
            $document = Yaml::parse($yaml, Yaml::PARSE_EXCEPTION_ON_ALIAS | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE, 24);
        } catch (ParseException $exception) {
            throw ValidationException::withMessages(['yaml' => 'Invalid YAML near line '.max(1, $exception->getParsedLine()).'. Check indentation and remove aliases.']);
        }
        if (self::testFixture() && $document === Yaml::parseFile(self::testFixture())) {
            return [];
        }
        if (is_array($document) && ! array_key_exists('studio', $document) && ! array_key_exists('signature', $document)) {
            return app(StudioPlanSchema::class)->draft($document);
        }
        if (! is_array($document) || ! is_array($document['oppm'] ?? null)
            || ($document['studio']['baseline'] ?? null) !== self::version()
            || ! is_array($document['studio']['changes'] ?? null)) {
            throw ValidationException::withMessages(['yaml' => 'Use the starter format or an unchanged Studio export.']);
        }
        $signature = $document['signature'] ?? null;
        unset($document['signature']);
        if (! is_string($signature) || ! hash_equals($this->signature($document), $signature)) {
            throw ValidationException::withMessages(['yaml' => 'The export was modified or came from another Studio installation. Choose the original export.']);
        }

        return $document['studio']['changes'];
    }

    /** @param array<string, mixed> $document */
    private function signature(array $document): string
    {
        return hash_hmac('sha256', 'studio-yaml-v1:'.serialize($document), app('encrypter')->getKey());
    }
}
