<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioObjectiveRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'id' => 'required|string',
            'short_label' => 'required|string|max:24',
            'target' => 'required|string|max:48',
        ];
    }
}
