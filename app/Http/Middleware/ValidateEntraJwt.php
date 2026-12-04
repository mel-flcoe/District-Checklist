<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\EntraOidcClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Skeleton Bearer JWT validation for SharePoint Option B (SPFx → PHP API).
 *
 * Production checklist (see README):
 * - Verify signature against Entra JWKS (AZURE_AD_JWKS_URI)
 * - Enforce iss, aud, tid/tenant, exp, nbf
 * - Map identity by email / preferred_username / upn only (no oid storage)
 * - Never trust a client-supplied user id
 */
class ValidateEntraJwt
{
    public function __construct(private EntraOidcClient $entra) {}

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
        $claims = $this->entra->decodeJwtPayload($jwt);

        if ($claims === []) {
            return response()->json([
                'error' => 'unauthorized',
                'message' => 'Malformed JWT.',
            ], 401);
        }

        if (! config('entra.api.allow_unverified_jwt')) {
            // Scaffold: cryptographic JWKS verification not wired yet.
            // Reject by default so local/dev must opt in with AZURE_AD_ALLOW_UNVERIFIED_JWT=true
            // or replace this branch with full JWKS validation before go-live.
            $verified = $this->verifyClaimsSkeleton($claims);
            if (! $verified) {
                return response()->json([
                    'error' => 'unauthorized',
                    'message' => 'JWT verification failed or is not fully configured. '
                        .'Complete JWKS validation before production; for local stubs set AZURE_AD_ALLOW_UNVERIFIED_JWT=true.',
                ], 401);
            }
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

    /**
     * Lightweight claim checks only (not a substitute for JWKS signature verify).
     *
     * @param  array<string, mixed>  $claims
     */
    private function verifyClaimsSkeleton(array $claims): bool
    {
        $audience = config('entra.api.audience');
        $issuer = config('entra.api.issuer');
        $tenantId = config('entra.tenant_id');

        if (! $audience || ! $issuer || ! $tenantId) {
            return false;
        }

        $tokenAud = $claims['aud'] ?? null;
        $audOk = is_string($tokenAud)
            ? hash_equals($audience, $tokenAud)
            : (is_array($tokenAud) && in_array($audience, $tokenAud, true));

        if (! $audOk) {
            return false;
        }

        if (($claims['iss'] ?? null) !== $issuer) {
            return false;
        }

        if (isset($claims['tid']) && $claims['tid'] !== $tenantId) {
            return false;
        }

        $now = time();
        if (isset($claims['exp']) && (int) $claims['exp'] < $now) {
            return false;
        }
        if (isset($claims['nbf']) && (int) $claims['nbf'] > $now + 60) {
            return false;
        }

        // Signature not verified here — wire firebase/php-jwt or similar + JWKS next.
        return false;
    }
}
