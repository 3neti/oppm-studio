<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioTimelineRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'milestones' => 'required|list',
            'milestones.*' => 'nullable|string|max:10|not_regex:/[\r\n]/',
        ];
    }
}
