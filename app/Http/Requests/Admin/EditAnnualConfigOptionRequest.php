<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

class EditAnnualConfigOptionRequest extends AnnualConfigEditorRequest
{
    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'group_key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            // Empty/absent label is allowed only for read-only (numeric/range) groups;
            // the controller substitutes the frozen label in that case.
            'label' => ['nullable', 'string', 'max:160'],
            'sort_order' => ['required', 'integer', 'min:1', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
