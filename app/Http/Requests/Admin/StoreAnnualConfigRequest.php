<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

class StoreAnnualConfigRequest extends AnnualConfigEditorRequest
{
    public function rules(): array
    {
        return [
            'academic_year' => ['required', 'string', 'regex:/^\d{4}\/\d{4}$/'],
            'institution_name' => ['required', 'string', 'max:160'],
            'institution_abbreviation' => ['required', 'string', 'max:40'],
        ];
    }
}
