<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class ManagedSchoolFilter
{
    /**
     * School managers can narrow district school lists to the schools they manage.
     * Default is off, which keeps every school visible.
     */
    public static function fromRequest(Request $request, ?User $user): bool
    {
        if (! $user || ! $user->managesSchools()) {
            return false;
        }

        if (! $request->exists('managed_only')) {
            return false;
        }

        return $request->boolean('managed_only');
    }
}
