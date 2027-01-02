<?php

namespace App\Http\Requests;

use App\Services\OppmYamlLoader;
use Illuminate\Foundation\Http\FormRequest;

class StudioCreateRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'project' => 'required|string|max:64',
            'leader' => 'required|string|max:24',
            'objective' => 'required|string|max:180',
            'days' => 'required|integer|min:1|max:'.OppmYamlLoader::MAX_PERIODS,
            'leads' => 'sometimes|list|max:3',
            'leads.*' => 'array:label,daily',
            'leads.*.label' => 'required|string|max:18|distinct:ignore_case|different:metric',
            'leads.*.daily' => 'required|integer|between:1,'.intdiv(999999999, max(1, min(36, $this->integer('days')))),
            'baseline' => 'sometimes|required|integer|between:0,999999999',
            'metric' => 'required|string|max:18',
            'target' => 'required|integer|between:1,999999999',
            'objectives' => 'sometimes|list|min:1|max:'.OppmYamlLoader::MAX_OBJECTIVES,
            'objectives.*' => 'array:label,target',
            'objectives.*.label' => 'required|string|max:24',
            'objectives.*.target' => 'required|string|max:48',
            'roles' => 'sometimes|list|min:1|max:'.OppmYamlLoader::MAX_ROLES,
            'roles.*' => 'array:code,name',
            'roles.*.code' => 'required|string|distinct|regex:/^[A-Z][A-Z0-9]{0,2}$/D',
            'roles.*.name' => 'required|string|max:24',
            'forecast' => 'sometimes|array:summary,manual',
            'forecast.summary' => 'array|max:'.OppmYamlLoader::MAX_FORECASTS,
            'forecast.manual' => 'array|max:'.OppmYamlLoader::MAX_FORECASTS,
            'forecast.manual.*' => 'required|string|max:160|not_regex:/[{}\r\n]/',
            'risks' => 'sometimes|list|max:'.OppmYamlLoader::MAX_RISKS,
            'risks.*' => 'array:id,title,status,target_or_threshold,review_day,objective_impact,raci',
            'tasks' => 'required|list|max:'.OppmYamlLoader::MAX_TASKS,
            'tasks.*' => 'array:title,start,end,key_results,raci',
            'tasks.*.key_results' => 'sometimes|required|list|max:'.OppmYamlLoader::MAX_OBJECTIVES,
            'tasks.*.key_results.*' => 'required|string',
            'tasks.*.raci' => 'sometimes|required|array|max:'.OppmYamlLoader::MAX_ROLES,
            'tasks.*.raci.*' => 'required|in:A,R,A/R,C,I',
            'tasks.*.title' => 'required|string|max:100',
            'tasks.*.start' => 'required|integer|min:1|lte:days',
            'tasks.*.end' => 'required|integer|gte:tasks.*.start|lte:days',
        ];
    }

    /** @return array<string,mixed> */
    public function plan(): array
    {
        $days = $this->integer('days');
        $metric = $this->validated('metric');
        $target = $this->integer('target');
        $leader = $this->validated('leader');

        $leads = $this->validated('leads', []);
        $dashboard = [['label' => $metric, 'current' => $this->integer('baseline'), 'target' => $target]];
        foreach ($leads as $lead) {
            $dashboard[] = ['label' => $lead['label'], 'current' => 0, 'target' => $days * (int) $lead['daily']];
        }

        $roles = $this->validated('roles', [['code' => 'PL', 'name' => $leader]]);
        $objectives = $this->validated('objectives', [['label' => $metric, 'target' => (string) $target]]);
        $results = [];
        foreach ($objectives as $index => $objective) {
            $results[] = ['id' => 'G'.($index + 1), 'short_label' => $objective['label'], 'target' => $objective['target']];
        }

        return ['oppm' => [
            'header' => ['project' => $this->validated('project'), 'project_leader' => $leader, 'date' => "Day 1 of $days", 'wig' => ['text' => $this->validated('objective')]],
            'timeline' => ['unit' => 'day', 'relative' => true, 'periods' => $days],
            'key_results' => $results,
            'stakeholders' => $roles,
            'initiatives' => array_map(fn (array $row): array => [
                'title' => $row['title'], 'start' => (int) $row['start'], 'end' => (int) $row['end'],
                'key_results' => $row['key_results'] ?? ['G1'],
                'raci' => $row['raci'] ?? [$roles[0]['code'] => 'A/R'],
            ], $this->validated('tasks')),
            'summary' => $this->validated('forecast.summary', []),
            'risks' => $this->validated('risks', []),
            'dashboard' => $dashboard,
            ...($leads ? ['execution' => ['wig' => $this->validated('objective'), 'outcome' => $metric, 'leads' => array_column($leads, 'label')]] : []),
        ]];
    }
}
