<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioDashboardRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'measures' => 'required|list|size:4',
            'measures.*' => 'array:current,target',
            'measures.*.current' => 'required|integer|min:0|max:999999999',
            'measures.*.target' => 'required|integer|min:1|max:999999999',
            'measures.1.current' => 'required|integer|gte:measures.0.current|max:999999999',
        ];
    }
}
