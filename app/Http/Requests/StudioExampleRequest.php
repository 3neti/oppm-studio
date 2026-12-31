<?php

namespace App\Http\Requests;

use App\Data\DashboardItemData;

class StudioExampleRequest extends StudioScheduleRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'currency_code' => 'exclude_unless:mode,mine|sometimes|string|in:'.implode(',', DashboardItemData::CURRENCIES),
            'budget' => 'exclude_unless:mode,mine|nullable|integer|between:1,999999999',
            'mode' => 'sometimes|in:explore,mine',
            'blank' => 'sometimes|boolean',
            'retry' => 'sometimes|boolean',
            'replace' => 'sometimes|boolean',
            'project' => 'exclude_unless:mode,mine|required|string|max:64',
            'leader' => 'exclude_unless:mode,mine|required|string|max:36',
            'objective' => 'exclude_unless:mode,mine|required|string|max:180',
        ] + ($this->input('mode') === 'mine' && $this->hasAny(['start_date', 'end_date', 'exclude_weekends', 'period_days']) ? parent::rules() : []);
    }
}
