<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AccountStatus;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared guard for the annual configuration editor: the route middleware is a
 * first filter, this authorization is the server-side decision point that
 * re-checks a FRESH user state before every action.
 */
abstract class AnnualConfigEditorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user()?->fresh();

        return $user !== null
            && $user->isAdmin()
            && $user->account_status === AccountStatus::ACTIVE
            && $user->getRoleNames()->all() === ['superadmin'];
    }
}
