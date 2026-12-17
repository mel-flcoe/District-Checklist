<?php

namespace App\Support;

use Illuminate\Http\Request;

class ShowInactive
{
    /**
     * Admin lists hide inactive rows unless the list toggle sends show_inactive=1.
     */
    public static function fromRequest(Request $request): bool
    {
        if (! $request->exists('show_inactive')) {
            return false;
        }

        return $request->boolean('show_inactive');
    }
}
