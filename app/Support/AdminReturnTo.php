<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminReturnTo
{
    /**
     * Redirect to a same-app admin return path when it is a user or school page.
     *
     * @param  array<string, mixed>  $fallbackParams
     */
    public static function redirect(
        Request $request,
        string $fallbackRoute,
        array $fallbackParams,
        string $status,
    ): RedirectResponse {
        $returnTo = $request->input('return_to', $request->query('return_to'));

        if (is_string($returnTo) && self::isSafe($returnTo)) {
            return redirect($returnTo)->with('status', $status);
        }

        return redirect()
            ->route($fallbackRoute, $fallbackParams)
            ->with('status', $status);
    }

    public static function isSafe(string $path): bool
    {
        if ($path === '' || str_contains($path, '://') || str_contains($path, '..') || str_contains($path, '\\')) {
            return false;
        }

        return (bool) preg_match('~^/admin/(users|schools)/\d+(\?.*)?$~', $path);
    }
}
