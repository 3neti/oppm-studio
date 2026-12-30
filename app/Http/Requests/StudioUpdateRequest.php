<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioUpdateRequest extends FormRequest
{
    /** @return array<string,string|list<string>> */
    public function rules(): array
    {
        $rules = [
            'proposal' => 'required|array:revision,changes',
            'proposal.revision' => 'required|string|size:16',
            'proposal.changes' => 'required|list|max:12',
            'proposal.changes.*' => 'required|array:ref,value',
            'proposal.changes.*.ref' => ['required', 'string', 'distinct', 'regex:/^(task|risk|metric)-[1-9][0-9]?$/D'],
            'proposal.changes.*.value' => 'required',
        ];
        if ($this->routeIs('studio.applyUpdate')) {
            $rules += ['proof' => 'required|string|size:64', 'approved' => 'required|list|max:12', 'approved.*' => 'required|string|distinct|max:10'];
        }

        return $rules;
    }
}
