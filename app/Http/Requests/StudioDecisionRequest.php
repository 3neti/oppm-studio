<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioDecisionRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'revision' => 'required|string|size:64',
            'date' => 'required|date_format:Y-m-d',
            'outcome' => 'required|string|in:Approved,Deferred,Rejected',
            'decision' => 'required|string|max:280|not_regex:/[\\r\\n]/',
            'owner' => 'required|string|max:60|not_regex:/[\\r\\n]/',
            'action' => 'required|string|max:160|not_regex:/[\\r\\n]/',
            'due' => 'required|date_format:Y-m-d|after_or_equal:date',
        ];
    }
}
