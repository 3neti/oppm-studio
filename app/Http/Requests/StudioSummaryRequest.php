<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioSummaryRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'heading' => 'required|string|in:Startup,Progress,Risk C,Risk F',
            'note' => ['present', 'nullable', 'required_unless:heading,Startup', 'string', 'max:160', 'not_regex:/[{}\r\n]/'],
        ];
    }
}
