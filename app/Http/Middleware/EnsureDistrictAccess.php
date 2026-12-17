<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * District Admin / District View gate.
 *
 * District Admin may read and write. District View may read the same admin
 * screens and cannot mutate. Both flags are app-managed on dc_user.
 */
class EnsureDistrictAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->is_disabled || ! $user->canViewDistrictAdmin()) {
            throw new HttpException(403, 'District Admin or District View access required.');
        }

        if (! $request->isMethodSafe() && ! $user->canEditDistrictAdmin()) {
            throw new HttpException(403, 'District View is read-only.');
        }

        return $next($request);
    }
}
