<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

class EditAnnualConfigDetailsRequest extends AnnualConfigEditorRequest
{
    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'institution_name' => ['required', 'string', 'max:160'],
            'institution_abbreviation' => ['required', 'string', 'max:40'],
            'age_reference_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
