<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioRemoveTaskRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return ['task' => 'required|integer|min:1'];
    }
}
