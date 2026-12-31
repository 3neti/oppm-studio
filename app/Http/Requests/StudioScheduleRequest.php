<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioScheduleRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'period_days' => 'sometimes|in:auto,1,3,7,14,31',
            'exclude_weekends' => 'sometimes|boolean',
        ];
    }
}
