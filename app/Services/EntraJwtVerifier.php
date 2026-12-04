<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

/**
 * Verify Entra access tokens for SharePoint Option B using tenant JWKS (no secrets).
 */
class EntraJwtVerifier
{
    public function __construct(private EntraOidcClient $entra) {}

    /**
     * Decode and validate a Bearer JWT. When allow_unverified_jwt is true (local stub),
     * skips cryptographic verification and claim audience checks.
     *
     * @return array<string, mixed>
     */
    public function verify(string $jwt): array
    {
        if (config('entra.api.allow_unverified_jwt')) {
            $claims = $this->entra->decodeJwtPayload($jwt);
            if ($claims === []) {
                throw new UnexpectedValueException('Malformed JWT.');
            }

            return $claims;
        }

        $jwksUri = config('entra.api.jwks_uri');
        $audience = config('entra.api.audience');
        $issuer = config('entra.api.issuer');
        $tenantId = config('entra.tenant_id');

        if (! $jwksUri || ! $audience || ! $issuer || ! $tenantId) {
            throw new UnexpectedValueException(
                'Entra API JWT validation is not configured. Set AZURE_AD_TENANT_ID, AZURE_AD_API_AUDIENCE, and JWKS/issuer.'
            );
        }

        $keys = $this->jwksKeySet($jwksUri);

        JWT::$leeway = 60;

        try {
            $decoded = JWT::decode($jwt, $keys);
        } catch (\Throwable $e) {
            throw new UnexpectedValueException('JWT signature or standard claim validation failed: '.$e->getMessage(), 0, $e);
        }

        /** @var array<string, mixed> $claims */
        $claims = json_decode(json_encode($decoded, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        $this->assertAppClaims($claims, $audience, $issuer, $tenantId);

        return $claims;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function assertAppClaims(array $claims, string $audience, string $issuer, string $tenantId): void
    {
        $tokenAud = $claims['aud'] ?? null;
        $audOk = is_string($tokenAud)
            ? hash_equals($audience, $tokenAud)
            : (is_array($tokenAud) && in_array($audience, $tokenAud, true));

        if (! $audOk) {
            throw new UnexpectedValueException('JWT audience mismatch.');
        }

        $tokenIss = $claims['iss'] ?? null;
        $allowedIssuers = array_values(array_unique(array_filter([
            $issuer,
            'https://sts.windows.net/'.$tenantId.'/',
            'https://login.microsoftonline.com/'.$tenantId.'/v2.0',
        ])));

        if (! is_string($tokenIss) || ! in_array($tokenIss, $allowedIssuers, true)) {
            throw new UnexpectedValueException('JWT issuer mismatch.');
        }

        if (isset($claims['tid']) && $claims['tid'] !== $tenantId) {
            throw new UnexpectedValueException('JWT tenant mismatch.');
        }
    }

    /**
     * @return array<string, \Firebase\JWT\Key>
     */
    private function jwksKeySet(string $jwksUri): array
    {
        $cacheKey = 'entra.jwks.'.sha1($jwksUri);

        /** @var array<string, mixed>|null $jwks */
        $jwks = Cache::remember($cacheKey, now()->addHours(12), function () use ($jwksUri) {
            $response = Http::timeout(10)->acceptJson()->get($jwksUri);

            if (! $response->successful()) {
                throw new UnexpectedValueException('Unable to fetch Entra JWKS from '.$jwksUri);
            }

            $body = $response->json();
            if (! is_array($body) || ! isset($body['keys']) || ! is_array($body['keys'])) {
                throw new UnexpectedValueException('Entra JWKS response was invalid.');
            }

            return $body;
        });

        try {
            return JWK::parseKeySet($jwks);
        } catch (\Throwable $e) {
            Cache::forget($cacheKey);
            throw new UnexpectedValueException('Unable to parse Entra JWKS: '.$e->getMessage(), 0, $e);
        }
    }
}
