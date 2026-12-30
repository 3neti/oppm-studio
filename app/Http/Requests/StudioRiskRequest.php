<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioRiskRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'review_day' => 'sometimes|nullable|integer|min:1',
            'manual_forecast' => 'sometimes|boolean',
            'risk' => 'required|integer|min:1',
            'title' => 'required|string|max:65',
            'status' => 'required|in:resolved,pending,immediate',
            'target_or_threshold' => 'required|string|max:110',
            'summary' => 'sometimes|required|string|max:160',
            'objective_impact' => 'present|array',
            'objective_impact.*' => 'nullable|in:direct,indirect',
            'raci' => 'required|array',
            'raci.*' => 'nullable|in:R,A,A/R,C,I',
        ];
    }
}
