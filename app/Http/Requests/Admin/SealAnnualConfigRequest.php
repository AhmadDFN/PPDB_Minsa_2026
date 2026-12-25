<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

class SealAnnualConfigRequest extends AnnualConfigEditorRequest
{
    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
    }
}
