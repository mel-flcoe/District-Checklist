<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * District Admin gate: requires an authenticated user with is_district_admin = 1.
 */
class EnsureDistrictAdmin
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
