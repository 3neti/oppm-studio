<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StudioPdfRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('studio.brandedPdf') && $this->has('comparison')) {
            $raw = $this->input('comparison');
            $report = is_string($raw) && strlen($raw) <= 160000 ? json_decode($raw, true, 8) : null;
            if (! is_array($report) || ! is_array($report['changes'] ?? null) || count($report['changes']) > 150 || ! is_array($report['sources'] ?? null) || count($report['sources']) !== 2) {
                $report = null;
            }
            $this->merge(['comparison' => $report]);
        }
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        if ($this->routeIs('studio.pdf') && $this->has('execution_map')) {
            return [
                'execution_map' => 'required|accepted',
                'copy' => 'sometimes|string|in:board,presenter,pair,annotated',
                'revision' => 'required|string|size:64',
                'map_day' => 'sometimes|integer|in:1,14,21',
                'download' => 'sometimes|boolean',
            ];
        }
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

        if ($this->routeIs('studio.brandedPdf') && $this->has('comparison')) {
            return $brand + [
                'comparison' => 'required|array:project,kind,from,to,narrative,sources,changes,pages',
                'comparison.pages' => 'sometimes|array|list|size:2',
                'comparison.pages.*' => 'required|integer|between:1,250',
                'comparison.project' => 'required|string|max:180',
                'comparison.kind' => 'required|in:Board book,Board packet,Meeting summary,Standalone OPPM',
                'comparison.from' => 'required|integer|between:1,98',
                'comparison.to' => 'required|integer|between:2,99|gt:comparison.from',
                'comparison.narrative' => 'required|string|max:8000',
                'comparison.sources' => 'required|array|list|size:2',
                'comparison.sources.*' => 'array:author,saved,classification,note',
                'comparison.sources.*.author' => 'required|string|max:80',
                'comparison.sources.*.saved' => 'required|date_format:Y-m-d H:i',
                'comparison.sources.*.classification' => 'required|in:Confidential,Internal,Restricted,Public',
                'comparison.sources.*.note' => 'required|string|max:400',
                'comparison.changes' => 'present|array|list|max:150',
                'comparison.changes.*' => 'array:label,date,before,after',
                'comparison.changes.*.date' => 'nullable|date_format:Y-m-d',
                'comparison.changes.*.label' => 'required|string|max:400',
                'comparison.changes.*.before' => 'required|string|max:900',
                'comparison.changes.*.after' => 'required|string|max:900',
            ];
        }

        if ($this->routeIs('studio.brandedPdf') && $this->has('weekly')) {
            return $brand + [
                'weekly' => 'required|date_format:Y-m-d',
                'weekly_packet' => 'sometimes|boolean',
                'sections' => 'required|list|size:6',
                'sections.*' => 'required|array:title,lines',
                'sections.*.title' => 'required|string|max:50|not_regex:/[[:cntrl:]]/',
                'sections.*.lines' => 'required|list|max:60',
                'sections.*.lines.*' => 'required|string|max:500|not_regex:/[[:cntrl:]]/',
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
            'consolidated' => 'sometimes|required|string|size:64|prohibits:meeting,historical,book_from,book_to,execution_map,size,appearance',
            'revision' => 'required_with:consolidated,meeting,book_from,book_to|string|size:64',
            'book_from' => 'required_with:book_to|date_format:Y-m-d|prohibits:meeting,historical,packet',
            'book_to' => 'required_with:book_from|date_format:Y-m-d|after:book_from',
            'meeting' => 'required_with:historical|date_format:Y-m-d',
            'historical' => 'sometimes|boolean',
            'packet' => 'sometimes|boolean',
        ];
    }
}
