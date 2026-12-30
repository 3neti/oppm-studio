<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioReorderRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'from' => 'required|integer|min:1',
            'to' => 'required|integer|min:1',
        ];
    }
}
