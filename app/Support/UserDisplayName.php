<?php

namespace App\Support;

use App\Models\User;

/**
 * Display name for a stored user. Missing users stay blank.
 */
final class UserDisplayName
{
    public static function for(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        $display = trim((string) $user->display_name);
        if ($display !== '') {
            return $display;
        }

        return trim($user->first_name.' '.$user->last_name);
    }
}
