<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Minimal confidential-client OIDC helper for Entra authorization code flow.
 * API Bearer tokens are verified via EntraJwtVerifier (tenant JWKS, no secrets).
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
            'scope' => implode(' ', $this->loginScopes()),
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
            'scope' => implode(' ', $this->loginScopes()),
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
     * Login scopes always include Graph User.Read so silent SSO can call /me.
     * OIDC-only scopes yield a UserInfo token; UserInfo does not return jobTitle.
     *
     * @return list<string>
     */
    public function loginScopes(): array
    {
        $configured = config('entra.scopes', ['openid', 'profile', 'email']);
        $scopes = is_array($configured) ? $configured : [];
        $scopes[] = 'User.Read';

        $normalized = [];
        foreach ($scopes as $scope) {
            $scope = trim((string) $scope);
            if ($scope !== '' && ! in_array($scope, $normalized, true)) {
                $normalized[] = $scope;
            }
        }

        return $normalized;
    }

    /**
     * Directory job title from the ID token, then Microsoft Graph /me.
     *
     * Entra Token configuration emits the optional ID-token claim as `jobTitle`.
     * Silent SSO often omits that optional claim, so login also reads Graph
     * GET /me `jobTitle` with a User.Read access token. UserInfo is not used:
     * Microsoft documents that endpoint as name/email only. `job_title` is
     * accepted if a tenant claims-mapping policy uses the snake_case name.
     *
     * @param  array{access_token?: string|null, claims?: array<string, mixed>}  $tokens
     */
    public function directoryTitleFromLogin(array $tokens): ?string
    {
        return $this->directoryProfileFromLogin($tokens)['title'];
    }

    /**
     * Names and title from the ID token, then Microsoft Graph /me for any omitted field.
     *
     * Silent SSO can omit optional ID-token claims. Graph /me with User.Read
     * returns givenName, surname, displayName, and jobTitle. A field that is
     * still missing stays null so the stored dc_user value is left unchanged.
     *
     * @param  array{access_token?: string|null, claims?: array<string, mixed>}  $tokens
     * @return array{first_name: ?string, last_name: ?string, display_name: ?string, title: ?string}
     */
    public function directoryProfileFromLogin(array $tokens): array
    {
        $claims = is_array($tokens['claims'] ?? null) ? $tokens['claims'] : [];
        $profile = [
            'first_name' => $this->nameFromClaims($claims, ['given_name', 'givenName'], 50),
            'last_name' => $this->nameFromClaims($claims, ['family_name', 'surname'], 50),
            'display_name' => $this->nameFromClaims($claims, ['name', 'displayName'], 120),
            'title' => $this->titleFromClaims($claims),
        ];

        $needsGraph = $profile['first_name'] === null
            || $profile['last_name'] === null
            || $profile['display_name'] === null
            || $profile['title'] === null;

        if (! $needsGraph) {
            return $profile;
        }

        $accessToken = $tokens['access_token'] ?? null;
        if (! is_string($accessToken) || $accessToken === '') {
            return $profile;
        }

        $graph = $this->profileFromGraph($accessToken);
        foreach (['first_name', 'last_name', 'display_name', 'title'] as $field) {
            if ($profile[$field] === null && $graph[$field] !== null) {
                $profile[$field] = $graph[$field];
            }
        }

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public function titleFromClaims(array $claims): ?string
    {
        foreach (['jobTitle', 'job_title'] as $key) {
            if (! array_key_exists($key, $claims) || $claims[$key] === null) {
                continue;
            }

            $value = $this->normalizeTitle((string) $claims[$key]);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  list<string>  $keys
     */
    public function nameFromClaims(array $claims, array $keys, int $max): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $claims) || $claims[$key] === null) {
                continue;
            }

            $value = $this->normalizeName((string) $claims[$key], $max);
            if ($value !== null) {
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

    /**
     * @return array{first_name: ?string, last_name: ?string, display_name: ?string, title: ?string}
     */
    private function profileFromGraph(string $accessToken): array
    {
        $empty = [
            'first_name' => null,
            'last_name' => null,
            'display_name' => null,
            'title' => null,
        ];

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->get('https://graph.microsoft.com/v1.0/me', [
                '$select' => 'givenName,surname,displayName,jobTitle',
            ]);

        if (! $response->successful()) {
            return $empty;
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            return $empty;
        }

        return [
            'first_name' => isset($payload['givenName']) && is_string($payload['givenName'])
                ? $this->normalizeName($payload['givenName'], 50)
                : null,
            'last_name' => isset($payload['surname']) && is_string($payload['surname'])
                ? $this->normalizeName($payload['surname'], 50)
                : null,
            'display_name' => isset($payload['displayName']) && is_string($payload['displayName'])
                ? $this->normalizeName($payload['displayName'], 120)
                : null,
            'title' => isset($payload['jobTitle']) && is_string($payload['jobTitle'])
                ? $this->normalizeTitle($payload['jobTitle'])
                : null,
        ];
    }

    private function normalizeTitle(string $title): ?string
    {
        return $this->normalizeName($title, 128);
    }

    private function normalizeName(string $value, int $max): ?string
    {
        $normalized = trim($value);
        if ($normalized === '') {
            return null;
        }

        return Str::of($normalized)->substr(0, $max)->toString();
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
