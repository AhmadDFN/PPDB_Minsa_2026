<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Rows per page for admin lists. The last choice is remembered for the staff member's session.
 */
final class ListPageSize
{
    /** @var list<int> */
    public const OPTIONS = [20, 50, 100];

    private const SESSION_KEY = 'admin.list_page_size';

    public static function resolve(Request $request): int
    {
        $chosen = (int) (is_scalar($request->query('per_page')) ? $request->query('per_page') : 0);

        if (in_array($chosen, self::OPTIONS, true)) {
            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $chosen);
            }

            return $chosen;
        }

        $remembered = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        return in_array($remembered, self::OPTIONS, true) ? $remembered : self::OPTIONS[0];
    }
}
