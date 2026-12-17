<?php

namespace App\Support;

use Illuminate\Http\Request;

class ShowInactive
{
    /**
     * Admin lists currently include inactive rows. Hide them only when the
     * list toggle sends show_inactive=0 (or another falsey value).
     */
    public static function fromRequest(Request $request): bool
    {
        if (! $request->exists('show_inactive')) {
            return true;
        }

        return $request->boolean('show_inactive');
    }
}
