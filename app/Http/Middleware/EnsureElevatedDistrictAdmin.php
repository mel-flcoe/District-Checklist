<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Elevated District Admin gate for daily notification send and activity logs.
 */
class EnsureElevatedDistrictAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canSendManualUserNotification()) {
            throw new HttpException(403, 'District Admin access required.');
        }

        return $next($request);
    }
}
