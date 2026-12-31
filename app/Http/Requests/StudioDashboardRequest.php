<?php

namespace App\Http\Requests;

use App\Data\DashboardItemData;
use App\Http\Middleware\RequireStudioPlan;
use Illuminate\Foundation\Http\FormRequest;

class StudioDashboardRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        $independent = RequireStudioPlan::active();

        return [
            'measures' => $independent ? 'required|list|min:1|max:4' : 'required|list|min:2|max:6',
            'measures.*' => 'array:current,target,label,currency,hidden,currency_code',
            'measures.*.label' => 'sometimes|required|string|max:18|distinct:ignore_case|not_regex:/[\r\n]/',
            'measures.*.currency_code' => $independent ? 'sometimes|string|in:'.implode(',', DashboardItemData::CURRENCIES) : 'prohibited',
            'measures.*.currency' => 'sometimes|boolean',
            'measures.*.hidden' => 'sometimes|boolean',
            'measures.*.current' => 'required|integer|min:0|max:999999999',
            'measures.*.target' => 'required|integer|min:1|max:999999999',
            'measures.1.current' => $independent ? 'sometimes|integer|min:0|max:999999999' : 'required|integer|gte:measures.0.current|max:999999999',
        ];
    }
}
