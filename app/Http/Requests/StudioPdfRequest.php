<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioPdfRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        $brand = [];
        if ($this->routeIs('studio.brandedBook', 'studio.brandedPdf')) {
            $brand = [
                'revision' => 'required|string|size:64',

                'archive_facts' => 'sometimes|boolean',
                'document_revision' => 'sometimes|integer|min:1|max:99',
                'organization' => 'required|string|max:48|not_regex:/[[:cntrl:]]/',
                'reference' => 'required|string|max:32|regex:/^[a-zA-Z0-9._ -]+$/D',
                'classification' => 'required|in:Confidential,Internal,Restricted,Public',
                'color' => 'required|string|regex:/^#[a-fA-F0-9]{6}$/D',
                'logo' => 'nullable|file|max:512|mimes:png,jpg,jpeg|mimetypes:image/png,image/jpeg|dimensions:max_width=2000,max_height=2000',
            ];
        }

        if ($this->routeIs('studio.brandedBook')) {
            return $brand + ['book_from' => 'required|date_format:Y-m-d', 'book_to' => 'required|date_format:Y-m-d|after:book_from'];
        }

        return $brand + [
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
