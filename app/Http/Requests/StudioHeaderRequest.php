<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioHeaderRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'project' => 'required|string|max:64',
            'project_leader' => 'required|string|max:36',
            'day' => 'required|integer|min:1',
            'objective' => 'required|string|max:180',
        ];
    }
}
