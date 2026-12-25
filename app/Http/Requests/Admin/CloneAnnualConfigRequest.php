<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

class CloneAnnualConfigRequest extends AnnualConfigEditorRequest
{
    public function rules(): array
    {
        return [
            'revision_id' => ['required', 'integer', 'min:1', 'exists:academic_year_config_revisions,id'],
            'academic_year' => ['required', 'string', 'regex:/^\d{4}\/\d{4}$/'],
        ];
    }
}
