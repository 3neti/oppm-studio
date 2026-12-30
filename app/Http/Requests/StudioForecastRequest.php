<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioForecastRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'action' => 'required|in:add,remove,restore,link',
            'heading' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z][A-Za-z0-9 &-]*$/'],
            'note' => ['required_if:action,add,link', 'nullable', 'string', 'max:160', 'not_regex:/[{}\r\n]/'],
            'status' => 'required_if:action,add|nullable|in:complete,in_progress,on_hold',
        ];
    }
}
