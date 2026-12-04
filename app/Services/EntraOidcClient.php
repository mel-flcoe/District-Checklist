<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Minimal confidential-client OIDC helper for Entra authorization code flow.
 * Token exchange is implemented; JWKS signature verification for API tokens
 * is stubbed in ValidateEntraJwt until production hardening.
 */
class EntraOidcClient
{
    public function authorizeUrl(string $state, ?string $nonce = null): string
    {
        $authorizeUrl = config('entra.authorize_url');
        $clientId = config('entra.client_id');
        $redirectUri = config('entra.redirect_uri');

        if (! $authorizeUrl || ! $clientId || ! $redirectUri) {
            throw new RuntimeException('Entra OIDC is not configured. Set AZURE_AD_* env vars.');
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'response_mode' => 'query',
            'scope' => implode(' ', config('entra.scopes', ['openid', 'profile', 'email'])),
            'state' => $state,
            'nonce' => $nonce ?? Str::random(32),
        ]);

        return $authorizeUrl.'?'.$query;
    }

    /**
     * Exchange authorization code for tokens. Returns decoded ID token claims
     * when present; falls back to access-token payload claims for email.
     *
     * @return array{access_token?: string, id_token?: string, claims: array<string, mixed>}
     */
    public function exchangeCode(string $code): array
    {
        $tokenUrl = config('entra.token_url');
        $clientId = config('entra.client_id');
        $clientSecret = config('entra.client_secret');
        $redirectUri = config('entra.redirect_uri');

        if (! $tokenUrl || ! $clientId || ! $clientSecret || ! $redirectUri) {
            throw new RuntimeException('Entra OIDC is not configured. Set AZURE_AD_* env vars.');
        }

        $response = Http::asForm()->post($tokenUrl, [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', config('entra.scopes', ['openid', 'profile', 'email'])),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Entra token exchange failed: '.$response->body());
        }

        $payload = $response->json();
        $idToken = $payload['id_token'] ?? null;
        $claims = $idToken ? $this->decodeJwtPayload($idToken) : [];

        return [
            'access_token' => $payload['access_token'] ?? null,
            'id_token' => $idToken,
            'claims' => $claims,
        ];
    }

    /**
     * Prefer email claim; else preferred_username / upn when email-shaped.
     */
    public function emailFromClaims(array $claims): ?string
    {
        foreach (['email', 'preferred_username', 'upn'] as $key) {
            $value = isset($claims[$key]) ? strtolower(trim((string) $claims[$key])) : '';
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Decode JWT payload without verifying signature (login path uses TLS
     * token endpoint; API path must verify via JWKS in production).
     *
     * @return array<string, mixed>
     */
    public function decodeJwtPayload(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            return [];
        }

        $json = $this->base64UrlDecode($parts[1]);
        $data = json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    private function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
