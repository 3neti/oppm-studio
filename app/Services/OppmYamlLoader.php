<?php

namespace App\Services;

use App\Data\OppmData;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;

class OppmYamlLoader
{
    public const MAX_FORECASTS = 4;

    public const MAX_METRICS = 4;

    public const MAX_PERIODS = 36;

    public const MAX_ROLES = 8;

    public const MAX_TASKS = 22;

    public const MAX_RISKS = 6;

    public const MAX_OBJECTIVES = 6;

    public function load(string $path): OppmData
    {
        if (! file_exists($path)) {
            throw new InvalidArgumentException("OPPM YAML file not found: {$path}");
        }

        $parsed = Yaml::parseFile($path);

        $root = Arr::get($parsed, 'oppm')
            ?? Arr::get($parsed, 'opmm'); // temporary support for current YAML typo

        if (! is_array($root)) {
            throw new InvalidArgumentException('Invalid OPPM YAML. Expected root key [oppm] or [opmm].');
        }

        $layout = dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME).'.layout.yaml';
        if (! isset($root['presentation']) && is_file($layout)) {
            $root['presentation'] = Yaml::parseFile($layout);
        }

        return $this->fromArray($root);
    }

    /** @param array<string,mixed> $root */
    public function fromArray(array $root): OppmData
    {
        $root['header']['subtitle'] ??= '';
        $root['timeline']['stage_bands'] ??= [];
        $root['risks'] ??= [];
        $root['dashboard'] ??= [];
        // Normalize period-based input to the original monthly DTO field names.
        if (isset($root['timeline']['periods'])) {
            $root['timeline']['horizon_months'] = $root['timeline']['periods'];
            foreach (['initiatives', 'timeline.stage_bands'] as $key) {
                $rows = Arr::get($root, $key, []);
                foreach ($rows as $i => $row) {
                    $rows[$i]['start_month'] = $row['start'] ?? null;
                    $rows[$i]['end_month'] = $row['end'] ?? null;
                    $rows[$i]['completed_months'] = $row['completed_periods'] ?? [];
                }
                Arr::set($root, $key, $rows);
            }
        }
        $validation = Validator::make($root, [
            'header.project' => 'required|string',
            'header.wig.text' => 'required|string',
            'timeline.horizon_months' => 'required|integer|between:1,'.self::MAX_PERIODS,
            'timeline.period_days' => 'sometimes|integer|in:1,3,7,14,31|required_with:timeline.end_date',
            'timeline.end_date' => 'nullable|date_format:Y-m-d|after_or_equal:timeline.start_date',
            'timeline.unit' => 'in:day,week,month',
            'timeline.relative' => 'boolean|prohibited_unless:timeline.unit,day',
            'timeline.start_date' => ($root['timeline']['relative'] ?? false)
                ? 'prohibited'
                : 'required_if:timeline.unit,week,day|date_format:Y-m-d',
            'key_results' => 'required|list|min:1|max:'.self::MAX_OBJECTIVES,
            'key_results.*.id' => 'required|string|distinct',
            'key_results.*.short_label' => 'required|string',
            'key_results.*.target' => 'required',
            'stakeholders' => 'required|list|min:1|max:'.self::MAX_ROLES,
            'stakeholders.*.code' => 'required|string|distinct',
            'stakeholders.*.capacity' => 'sometimes|required|array:basis,limit,from,to,monthly_hours|required_array_keys:basis,limit,from,to',
            'stakeholders.*.capacity.basis' => 'sometimes|required|string|in:full-time,part-time',
            'stakeholders.*.capacity.monthly_hours' => 'sometimes|required|integer:strict|between:1,744',
            'stakeholders.*.capacity.limit' => 'sometimes|required|integer:strict|between:1,12',
            'stakeholders.*.capacity.from' => 'sometimes|required|integer:strict|between:1,36',
            'stakeholders.*.capacity.to' => 'sometimes|required|integer:strict|between:1,36|gte:stakeholders.*.capacity.from',
            'stakeholders.*.role' => 'sometimes|required|string|max:48',
            'stakeholders.*.name' => 'required|string',
            'initiatives' => 'required|list|min:1|max:'.self::MAX_TASKS,
            'initiatives.*.tor_references' => 'list|min:1|max:2',
            'initiatives.*.tor_references.*' => 'required|string',
            'initiatives.*.key_results' => 'list',
            'initiatives.*.completed_months' => 'list',
            'initiatives.*.completed_key_results' => 'list',
            'initiatives.*.raci' => 'array',
            'initiatives.*.raci.*' => 'in:R,A,C,I,A/R,R/A',
            'initiatives.*.on_hold' => 'boolean',
            'initiatives.*.estimated_hours' => 'sometimes|required|integer:strict|between:1,26784',
            'initiatives.*.title' => 'required|string',
            'initiatives.*.start_month' => 'required|integer|min:1',
            'initiatives.*.end_month' => 'required|integer|gte:initiatives.*.start_month|lte:timeline.horizon_months',
            'risks' => 'list|max:'.self::MAX_RISKS,
            'risks.*.status' => 'in:resolved,pending,immediate',
            'risks.*.dependency' => 'required_with:risks.*.dependency_role|string|max:16',
            'risks.*.dependency_role' => 'required_with:risks.*.dependency|in:blocker,watch',
            'risks.*.id' => 'required|distinct',
            'risks.*.raci' => 'array',
            'risks.*.raci.*' => 'in:R,A,C,I,A/R,R/A',
            'risks.*.objective_impact' => 'array',
            'risks.*.title' => 'required|string',
            'risks.*.objective_impact.*' => 'in:direct,indirect',
            'dashboard' => 'list',
            'dashboard.*.label' => 'required|string|distinct',
            'presentation' => 'array',
            'presentation.summary_status' => 'array',
            'presentation.summary_status.*' => 'in:complete,in_progress,on_hold,not_started',
            'presentation.color_tasks' => 'boolean',
            'presentation.dashboard' => 'in:task_status,measures',
            'presentation.diagonal_width' => 'numeric|between:0.5,1.5',
            'presentation.measures' => 'array|min:1|max:4',
            'presentation.measures.*.label' => 'required|string',
            'presentation.pipeline.input' => 'required_with:presentation.pipeline|string',
            'presentation.pipeline.output' => 'required_with:presentation.pipeline|string',
            'presentation.outlook' => 'required_with:presentation.pipeline|array|required_array_keys:met,empty,covered,pending',
            'summary' => 'array|max:'.self::MAX_FORECASTS,
            'summary.*' => 'required|string',
        ]);
        if ($validation->fails()) {
            throw new InvalidArgumentException($validation->errors()->first());
        }
        $ids = array_column($root['key_results'], 'id');
        $labels = array_column($root['dashboard'], 'label');
        if (count($root['presentation']['measures'] ?? $labels) > self::MAX_METRICS) {
            throw new InvalidArgumentException('The chart fits four measures. Group dashboard values using presentation.measures.');
        }
        foreach ($root['presentation']['measures'] ?? [] as $measure) {
            foreach (['current', 'target', 'secondary'] as $field) {
                if (($field !== 'secondary' || isset($measure[$field])) && ! in_array($measure[$field] ?? null, $labels, true)) {
                    throw new InvalidArgumentException("Unknown dashboard reference for {$field}.");
                }
            }
        }
        foreach ($root['presentation']['pipeline'] ?? [] as $key) {
            if (! isset($root['presentation']['measures'][$key])) {
                throw new InvalidArgumentException("Unknown pipeline measure: {$key}");
            }
        }
        foreach ($root['initiatives'] as $row) {
            if (array_diff($row['completed_months'] ?? [], range($row['start_month'], $row['end_month']))
                || array_diff($row['completed_key_results'] ?? [], $row['key_results'] ?? [])) {
                throw new InvalidArgumentException('Completion outside planned work for '.$row['title']);
            }
        }
        $codes = array_column($root['stakeholders'], 'code');
        foreach ([...$root['initiatives'], ...$root['risks']] as $row) {
            if (array_diff(array_keys($row['raci'] ?? []), $codes)
                || array_diff($row['key_results'] ?? [], $ids)
                || array_diff(array_keys($row['objective_impact'] ?? []), $ids)) {
                throw new InvalidArgumentException('Unknown stakeholder or objective in '.$row['title']);
            }
        }

        $plan = OppmData::from($root);
        foreach ($plan->initiatives as $index => $task) {
            if (! array_key_exists('completed_key_results', $root['initiatives'][$index])) {
                $task->recordAccomplishments($task->completed_months);
            }
        }

        return $plan;
    }
}
