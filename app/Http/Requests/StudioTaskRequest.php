<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioTaskRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'task' => 'required|integer|min:1',
            'title' => 'required|string|max:100',
            'start_month' => 'required|integer|min:1',
            'end_month' => 'required|integer|gte:start_month',
            'key_results' => 'present|list',
            'key_results.*' => 'string|distinct',
            'tor_references' => 'present|list|max:2',
            'tor_references.*' => 'required|string|max:80',
            'raci' => 'required|array',
            'raci.*' => 'nullable|in:R,A,A/R,C,I',
        ];
    }
}
