<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

final class ListFilter
{
    /** A trimmed text filter; anything that is not text (for example ?search[]=x) counts as empty. */
    public static function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
