<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioPeriodRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'action' => 'required|in:before,after,remove',
            'day' => 'required|integer|min:1',
            'days' => 'required|integer|min:1',
        ];
    }
}
