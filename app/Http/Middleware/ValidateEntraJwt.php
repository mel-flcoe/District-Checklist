<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\EntraJwtVerifier;
use App\Services\EntraOidcClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/**
 * Bearer JWT validation for SharePoint Option B (SPFx → PHP API).
 *
 * - Verify signature against Entra JWKS (AZURE_AD_JWKS_URI) — no client secret required
 * - Enforce iss, aud, tid/tenant, exp, nbf
 * - Map identity by email / preferred_username / upn only (no oid storage)
 * - Never trust a client-supplied user id
 */
class ValidateEntraJwt
{
    public function __construct(
        private EntraOidcClient $entra,
        private EntraJwtVerifier $verifier,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            return response()->json([
                'error' => 'unauthorized',
                'message' => 'Missing or invalid Authorization Bearer token.',
            ], 401);
        }

        $jwt = $matches[1];

        try {
            $claims = $this->verifier->verify($jwt);
        } catch (UnexpectedValueException $e) {
            return response()->json([
                'error' => 'unauthorized',
                'message' => $e->getMessage(),
            ], 401);
        }

        $email = $this->entra->emailFromClaims($claims);
        if (! $email) {
            return response()->json([
                'error' => 'unauthorized',
                'message' => 'Token has no email/UPN claim.',
            ], 401);
        }

        $user = User::findActiveByEmail($email);
        if (! $user) {
            return response()->json([
                'error' => 'forbidden',
                'message' => 'No active District Checklist user for this identity.',
            ], 403);
        }

        $request->attributes->set('dc_user', $user);
        $request->attributes->set('entra_claims', $claims);
        auth()->setUser($user);

        return $next($request);
    }
}
