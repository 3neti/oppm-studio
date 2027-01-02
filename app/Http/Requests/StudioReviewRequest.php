<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioReviewRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'revision' => 'required|string|size:64',
            'date' => 'required|date_format:Y-m-d',
            'next' => 'required|date_format:Y-m-d|after:date',
            'escalationResults' => 'sometimes|array',
            'escalationResults.*' => 'required|string|in:Done,Carry forward',
            'decisionResults' => 'sometimes|array',
            'decisionResults.*' => 'required|string|in:Done,Carry forward',
            'results' => 'present|list|max:6',
            'results.*' => 'required|in:Done,Missed,Carry forward',
            'commitments' => 'present|list|max:6',
            'commitments.*' => 'required|array:owner,action',
            'commitments.*.owner' => 'required|string|max:60|not_regex:/[\\r\\n]/',
            'commitments.*.action' => 'required|string|max:160|not_regex:/[\\r\\n]/',
        ];
    }
}
