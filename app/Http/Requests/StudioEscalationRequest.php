<?php

namespace App\Http\Requests;

use App\Services\LocalProjects;
use Illuminate\Foundation\Http\FormRequest;

class StudioEscalationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return LocalProjects::available($this);
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'revision' => 'required|string|size:64',
            'issue' => 'required|string|size:64',
            'step' => 'required|in:acknowledge,request',
            'date' => 'required|date_format:Y-m-d',
            'due' => 'exclude_unless:step,request|required|date_format:Y-m-d|after_or_equal:date',
            'action' => 'exclude_unless:step,request|required|string|max:160|not_regex:/[\\r\\n]/',
        ];
    }
}
