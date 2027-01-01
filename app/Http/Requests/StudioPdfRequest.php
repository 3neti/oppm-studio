<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioPdfRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'size' => 'sometimes|string|in:A4,A3',
            'appearance' => 'sometimes|string|in:color,monochrome',
            'download' => 'sometimes|boolean',
            'filename' => 'sometimes|required|string|max:120|regex:/^[a-zA-Z0-9][a-zA-Z0-9 _-]*$/D',
            'revision' => 'required_with:meeting,book_from,book_to|string|size:64',
            'book_from' => 'required_with:book_to|date_format:Y-m-d|prohibits:meeting,historical,packet',
            'book_to' => 'required_with:book_from|date_format:Y-m-d|after:book_from',
            'meeting' => 'required_with:historical|date_format:Y-m-d',
            'historical' => 'sometimes|boolean',
            'packet' => 'sometimes|boolean',
        ];
    }
}
