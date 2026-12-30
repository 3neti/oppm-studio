<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioRoleRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        $rules = ['code' => 'required|string|regex:/^[A-Z][A-Z0-9]{0,2}$/'];

        if ($this->isMethod('POST')) {
            $rules += [
                'name' => 'required|string|max:24',
                'tasks' => 'required|list',
                'tasks.*' => 'nullable|string|in:R,A,A/R,C,I',
                'risks' => 'present|list',
                'risks.*' => 'nullable|string|in:R,A,A/R,C,I',
            ];
        }

        return $rules;
    }
}
