<?php

namespace App\Services;

use App\Data\DashboardItemData;
use App\Data\OppmData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StudioPlanSchema
{
    public function __construct(private OppmYamlLoader $loader) {}

    /**
     * @param  array<string,mixed>  $document
     * @return array<string,mixed>
     */
    public function draft(array $document): array
    {
        if (count($document, COUNT_RECURSIVE) > 4096) {
            $this->invalid('This plan contains too many fields for one page. Use the limits in the starter.');
        }
        $validator = Validator::make($document, [
            'oppm' => 'required|array:header,timeline,key_results,stakeholders,initiatives,risks,dashboard,summary,execution',
        ]);
        if ($validator->fails() || array_keys($document) !== ['oppm']) {
            $this->invalid('Use one oppm root with the fields in the starter. Do not include Studio metadata.');
        }
        $root = $document['oppm'];
        $integer = 'integer:strict';
        $assignment = 'string|in:R,A,A/R,C,I';
        $validator = Validator::make($root, [
            'header' => 'required|array:project,project_leader,date,wig',
            'header.project' => 'required|string|max:64',
            'header.project_leader' => 'required|string|max:36',
            'header.date' => 'required|string|regex:/^Day [1-9][0-9]? of [1-9][0-9]?$/D',
            'header.wig' => 'required|array:text',
            'header.wig.text' => 'required|string|max:180',
            'timeline' => 'required|array:unit,relative,periods,stage_bands,start_date,exclude_weekends,period_days,end_date',
            'timeline.period_days' => 'sometimes|integer|in:1,3,7,14,31|required_with:timeline.end_date|prohibited_if:timeline.relative,true',
            'timeline.end_date' => 'nullable|date_format:Y-m-d|after_or_equal:timeline.start_date|prohibited_if:timeline.relative,true',
            'timeline.unit' => 'required|in:day',
            'timeline.relative' => 'required|boolean:strict',
            'timeline.start_date' => ($root['timeline']['relative'] ?? true) ? 'prohibited' : 'required|date_format:Y-m-d',
            'timeline.exclude_weekends' => 'sometimes|boolean:strict',
            'timeline.periods' => "required|$integer|between:1,".OppmYamlLoader::MAX_PERIODS,
            'timeline.stage_bands' => 'list|max:36',
            'timeline.stage_bands.*' => 'array:label,start,end',
            'timeline.stage_bands.*.label' => 'required|string|max:10',
            'timeline.stage_bands.*.start' => "required|$integer|min:1|distinct|lte:timeline.periods",
            'timeline.stage_bands.*.end' => "required|$integer|same:timeline.stage_bands.*.start",
            'key_results' => 'required|list|max:'.OppmYamlLoader::MAX_OBJECTIVES,
            'key_results.*' => 'array:id,short_label,target',
            'key_results.*.id' => 'required|string|distinct|regex:/^[A-Z][A-Z0-9]{0,5}$/D',
            'key_results.*.short_label' => 'required|string|max:24',
            'key_results.*.target' => 'required|string|max:48',
            'stakeholders' => 'required|list|max:'.OppmYamlLoader::MAX_ROLES,
            'stakeholders.*' => 'array:code,name,role,capacity',
            'stakeholders.*.capacity' => 'sometimes|required|array:basis,limit,from,to,monthly_hours|required_array_keys:basis,limit,from,to',
            'stakeholders.*.capacity.basis' => 'sometimes|required|string|in:full-time,part-time',
            'stakeholders.*.capacity.monthly_hours' => 'sometimes|required|integer:strict|between:1,744',
            'stakeholders.*.capacity.limit' => 'sometimes|required|integer:strict|between:1,12',
            'stakeholders.*.capacity.from' => 'sometimes|required|integer:strict|between:1,36',
            'stakeholders.*.capacity.to' => 'sometimes|required|integer:strict|between:1,36|gte:stakeholders.*.capacity.from',
            'stakeholders.*.role' => 'sometimes|required|string|max:48',
            'stakeholders.*.code' => 'required|string|distinct|regex:/^[A-Z][A-Z0-9]{0,2}$/D',
            'stakeholders.*.name' => 'required|string|max:24',
            'initiatives' => 'required|list|max:'.OppmYamlLoader::MAX_TASKS,
            'initiatives.*' => 'array:title,start,end,completed_periods,key_results,raci,tor_references,on_hold,estimated_hours',
            'initiatives.*.estimated_hours' => 'sometimes|required|integer:strict|between:1,26784',
            'initiatives.*.title' => 'required|string|max:100',
            'initiatives.*.start' => "required|$integer|min:1",
            'initiatives.*.end' => "required|$integer|gte:initiatives.*.start|lte:timeline.periods",
            'initiatives.*.completed_periods' => 'list|max:36',
            'initiatives.*.completed_periods.*' => $integer,
            'initiatives.*.key_results' => 'required|list|max:6',
            'initiatives.*.key_results.*' => 'string',
            'initiatives.*.raci' => 'required|array|max:8',
            'initiatives.*.raci.*' => $assignment,
            'initiatives.*.tor_references' => 'list|max:2',
            'initiatives.*.tor_references.*' => 'required|string|max:80',
            'initiatives.*.on_hold' => 'boolean:strict',
            'risks' => 'list|max:'.OppmYamlLoader::MAX_RISKS,
            'risks.*' => 'array:id,title,status,target_or_threshold,review_day,objective_impact,raci',
            'risks.*.id' => 'required|string|distinct|regex:/^[A-Z]$/D',
            'risks.*.title' => 'required|string|max:65',
            'risks.*.status' => 'required|string|in:resolved,pending,immediate',
            'risks.*.target_or_threshold' => 'required|string|max:110',
            'risks.*.review_day' => "$integer|min:1|lte:timeline.periods",
            'risks.*.objective_impact' => 'array|max:6',
            'risks.*.objective_impact.*' => 'string|in:direct,indirect',
            'risks.*.raci' => 'required|array|max:8',
            'risks.*.raci.*' => $assignment,
            'dashboard' => 'required|list|max:'.OppmYamlLoader::MAX_METRICS,
            'dashboard.*' => 'array:label,current,target,currency,currency_code',
            'dashboard.*.label' => 'required|string|max:18|distinct:ignore_case',
            'dashboard.*.current' => "required|$integer|between:0,999999999",
            'dashboard.*.target' => "required|$integer|between:1,999999999",
            'dashboard.*.currency_code' => 'sometimes|string|in:'.implode(',', DashboardItemData::CURRENCIES),
            'dashboard.*.currency' => 'boolean:strict',
            'summary' => 'array|max:'.OppmYamlLoader::MAX_FORECASTS,
            'summary.*' => 'required|string|max:160|not_regex:/[{}\r\n]/',
        ]);
        if ($validator->fails()) {
            $this->invalid($validator->errors()->keys()[0].' — '.$validator->errors()->first());
        }
        if (($root['timeline']['exclude_weekends'] ?? false) && ($root['timeline']['relative'] || CarbonImmutable::parse($root['timeline']['start_date'])->isWeekend())) {
            $this->invalid('A weekday schedule must start on a weekday.');
        }
        $periods = $root['timeline']['periods'];
        [$day,$total] = sscanf($root['header']['date'], 'Day %d of %d');
        if ($day > $periods || $total !== $periods) {
            $this->invalid("header.date must be Day 1 through Day $periods of $periods.");
        }
        if (array_key_exists('execution', $root)) {
            $this->validateExecution($root['execution'], array_column($root['dashboard'], 'label'), $periods, range(0, count($root['initiatives']) - 1));
        }
        $ids = array_column($root['key_results'], 'id');
        $codes = array_column($root['stakeholders'], 'code');
        $root['risks'] ??= [];
        foreach (['initiatives', 'risks'] as $section) {
            foreach ($root[$section] as $i => $row) {
                $name = ($section === 'risks' ? 'Risk ' : 'Task ').($i + 1);
                $links = $row['key_results'] ?? array_keys($row['objective_impact'] ?? []);
                if (array_diff($links, $ids) || count(array_unique($links)) !== count($links)) {
                    $this->invalid("$name must use unique objectives from ".implode(', ', $ids).'.');
                }
                $unknown = array_diff(array_keys($row['raci']), $codes);
                if ($unknown) {
                    $code = mb_substr((string) reset($unknown), 0, 24);
                    $this->invalid("$name has an unknown role “{$code}” in RACI. Choose ".implode(', ', $codes).'.');
                }
            }
        }
        foreach ($root['initiatives'] as $i => $task) {
            $days = $task['completed_periods'] ?? [];
            if (array_diff($days, range($task['start'], $task['end'])) || count(array_unique($days)) !== count($days)) {
                $this->invalid('Task '.($i + 1).' needs unique completed days between '.$task['start'].' and '.$task['end'].'.');
            }
        }
        $headings = array_map('strtolower', array_keys($root['summary'] ?? []));
        if (count($headings) !== count(array_unique($headings)) || (in_array('progress', $headings, true) && ! isset($root['summary']['Progress']))) {
            $this->invalid('Use distinct summary headings and spell Progress with a capital P.');
        }
        $draft = [];
        foreach ($root['summary'] ?? [] as $heading => $note) {
            if (! is_string($heading) || ! preg_match('/^[A-Za-z][A-Za-z0-9 &-]{0,11}$/D', $heading) || preg_match('/^(startup$|risk )/i', $heading)) {
                $this->invalid('Use summary headings up to 12 characters. Startup and Risk headings are reserved.');
            }
            if ($heading === 'Progress') {
                if (mb_strlen($note) > 100) {
                    $this->invalid('summary.Progress must fit 100 characters.');
                }
                $draft['notes']['Progress'] = $note;
            } else {
                $draft['customForecasts'][$heading] = ['note' => $note, 'status' => 'in_progress'];
            }
        }
        if (count($draft['customForecasts'] ?? []) >= OppmYamlLoader::MAX_FORECASTS) {
            $this->invalid('Leave a row for the automatic Progress summary.');
        }
        foreach (['key_results' => ['objectives', 'G', OppmYamlLoader::MAX_OBJECTIVES], 'risks' => ['risks', '', OppmYamlLoader::MAX_RISKS]] as $section => [$key,$prefix,$limit]) {
            $used = array_column($root[$section], 'id');
            for ($slot = count($used),$candidate = 1; $slot < $limit; $slot++) {
                do {
                    $id = $prefix === '' ? chr(64 + $candidate) : $prefix.$candidate;
                    $candidate++;
                } while (in_array($id, $used, true));
                $draft[$section === 'risks' ? 'riskIds' : 'objectiveIds'][$slot] = $id;
                $draft[$key][$slot] = ['removed' => $id, 'forecast' => false];
            }
        }
        $draft['source'] = $root;
        try {
            $this->baseline($root);
        } catch (\InvalidArgumentException $exception) {
            $this->invalid($exception->getMessage());
        }

        return $draft;
    }

    /** @param array<string,mixed> $root */
    public function baseline(array $root): OppmData
    {
        unset($root['execution']);
        foreach ($root['dashboard'] as $i => $row) {
            foreach (['current', 'target'] as $field) {
                $root['dashboard'][$i][$field] = DashboardItemData::prefix(! empty($row['currency']), $row['currency_code'] ?? null).number_format($row[$field]);
            }
            unset($root['dashboard'][$i]['currency'],$root['dashboard'][$i]['currency_code']);
        }
        $root['summary'] = ['Progress' => '{complete} of {total} tasks complete, {in_progress} in progress, {not_started} pending.'];
        $root['presentation'] = ['color_tasks' => true, 'summary_status' => ['Progress' => 'in_progress']];

        return $this->loader->fromArray($root);
    }

    /** @param list<string> $labels
     * @param  list<int>  $keys
     */
    public function validateExecution(mixed $execution, array $labels, int $periods, array $keys): void
    {
        $integer = 'integer:strict';
        $validator = Validator::make(compact('execution'), [
            'execution' => 'sometimes|array:wig,leads,checkpoints,outcome,lead_metric,lead_task,checkpoint,decision',
            'execution.outcome' => 'sometimes|required|string|max:18',
            'execution.lead_metric' => 'sometimes|required|string|max:18',
            'execution.lead_task' => "sometimes|required|$integer|min:1",
            'execution.checkpoint' => 'sometimes|array:metric,period,target|required_array_keys:metric,period,target',
            'execution.checkpoint.metric' => 'sometimes|required|string|max:18',
            'execution.checkpoint.period' => "sometimes|required|$integer|min:1|max:$periods",
            'execution.checkpoint.target' => "sometimes|required|$integer|between:0,999999999",
            'execution.decision' => 'sometimes|required|string|max:180',

            'execution.wig' => 'sometimes|required|string|max:180',
            'execution.leads' => 'sometimes|list|max:4|prohibits:execution.lead_metric',
            'execution.leads.*' => 'required|string|max:18|distinct',
            'execution.checkpoints' => 'sometimes|list|max:12|prohibits:execution.checkpoint',
            'execution.checkpoints.*' => 'required|array:metric,period,target|required_array_keys:metric,period,target',
            'execution.checkpoints.*.metric' => 'required|string|max:18',
            'execution.checkpoints.*.period' => "required|$integer|min:1|max:$periods",
            'execution.checkpoints.*.target' => "required|$integer|between:0,999999999",

        ]);
        if ($validator->fails()) {
            $this->invalid($validator->errors()->first());
        }
        $leads = $execution['leads'] ?? (isset($execution['lead_metric']) ? [$execution['lead_metric']] : []);
        $checks = $execution['checkpoints'] ?? (isset($execution['checkpoint']) ? [$execution['checkpoint']] : []);
        foreach ([$execution['outcome'] ?? null, ...$leads, ...array_column($checks, 'metric')] as $label) {
            if ($label !== null && ! in_array($label, $labels, true)) {
                $this->invalid('Choose an existing dashboard metric.');
            }
        }
        if (in_array($execution['outcome'] ?? null, $leads, true)) {
            $this->invalid('Use separate outcome and lead measures.');
        }
        if (isset($execution['lead_task']) && ! in_array($execution['lead_task'] - 1, $keys, true)) {
            $this->invalid('Choose an existing lead task.');
        }
        $seen = [];
        foreach ($checks as $check) {
            if (isset($seen[$check['metric']][$check['period']])) {
                $this->invalid('Use one target per metric per period.');
            }
            $seen[$check['metric']][$check['period']] = true;
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['yaml' => $message]);
    }
}
