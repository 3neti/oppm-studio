<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioExecutionRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return ['execution' => 'present|array'];
    }
}
