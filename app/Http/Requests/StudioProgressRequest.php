<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioProgressRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'task' => 'required|integer|min:1',
            'kind' => 'required|in:day',
            'marker' => 'required|integer|min:1',
            'complete' => 'required|boolean',
            'scope' => $this->boolean('complete') ? 'sometimes|in:through,entire' : 'missing',
        ];
    }
}
