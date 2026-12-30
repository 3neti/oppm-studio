<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioRemoveRiskRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return ['risk' => 'required|integer|min:1', 'id' => 'required|string'];
    }
}
