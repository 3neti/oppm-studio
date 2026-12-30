<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioSummaryRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'manual_forecast' => 'sometimes|boolean',
            'status' => 'sometimes|in:complete,in_progress,on_hold',
            'heading' => 'required|string|max:12',
            'note' => ['present', 'nullable', 'required_unless:heading,Startup', 'string', 'max:160', 'not_regex:/[{}\r\n]/'],
        ];
    }
}
