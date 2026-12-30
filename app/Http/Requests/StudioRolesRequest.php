<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioRolesRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'names' => 'required|array',
            'names.*' => 'required|string|max:24',
            'tasks' => 'required|list',
            'tasks.*' => 'required|array',
            'tasks.*.*' => 'nullable|string|in:R,A,A/R,C,I',
            'risks' => 'required|list',
            'risks.*' => 'required|array',
            'risks.*.*' => 'nullable|string|in:R,A,A/R,C,I',
        ];
    }
}
