<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Elevated District Admin gate for activity log screens and exports.
 */
class EnsureElevatedDistrictAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->is_disabled || ! $user->is_district_admin) {
            throw new HttpException(403, 'District Admin access required.');
        }

        return $next($request);
    }
}
