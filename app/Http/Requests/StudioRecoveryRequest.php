<?php

namespace App\Http\Requests;

use App\Services\LocalProjects;
use Illuminate\Foundation\Http\FormRequest;

class StudioRecoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return LocalProjects::available($this);
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'revision' => 'required|string|size:64',
            'id' => 'required|uuid',
            'version' => 'required|size:64|string',
            'step' => 'required|in:submit,accept,reopen,evidence,close',
            'completed' => 'exclude_unless:step,evidence|required|date_format:Y-m-d',
            'evidence' => 'exclude_unless:step,evidence|required|string|max:800',
            'reference' => 'exclude_unless:step,evidence|required|string|max:200',
            'review' => 'exclude_unless:step,close|required|string|max:400',
            'plan' => 'exclude_unless:step,submit|required|string|max:800',
            'finish' => 'exclude_unless:step,submit|required|date_format:Y-m-d',
            'feedback' => 'exclude_unless:step,reopen|required|string|max:400',
        ];
    }
}
