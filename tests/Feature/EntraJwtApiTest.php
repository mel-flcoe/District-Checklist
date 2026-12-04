<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskMaterializer;
use Carbon\Carbon;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EntraJwtApiTest extends TestCase
{
    use RefreshDatabase;

    /** @var resource|\OpenSSLAsymmetricKey|null */
    private $privateKey;

    private string $publicKeyPem = '';

    private string $tenantId = '11111111-1111-1111-1111-111111111111';

    private string $audience = 'api://district-checklist-test';

    private string $issuer;

    private string $jwksUri = 'https://login.microsoftonline.com/test/discovery/v2.0/keys';

    protected function setUp(): void
    {
        parent::setUp();

        $this->issuer = 'https://login.microsoftonline.com/'.$this->tenantId.'/v2.0';

        $keypair = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($keypair);

        openssl_pkey_export($keypair, $privatePem);
        $this->privateKey = openssl_pkey_get_private($privatePem);
        $details = openssl_pkey_get_details($keypair);
        $this->publicKeyPem = $details['key'];

        config([
            'entra.tenant_id' => $this->tenantId,
            'entra.api.audience' => $this->audience,
            'entra.api.issuer' => $this->issuer,
            'entra.api.jwks_uri' => $this->jwksUri,
            'entra.api.allow_unverified_jwt' => false,
            'cors.allowed_origins' => ['https://flcoe.sharepoint.com'],
        ]);

        Cache::flush();
        $this->fakeJwks();
    }

    public function test_jwks_signed_token_returns_caller_tasks_only(): void
    {
        [$userA, $instance] = $this->seedAssignedTask();

        $jwt = $this->signJwt([
            'aud' => $this->audience,
            'iss' => $this->issuer,
            'tid' => $this->tenantId,
            'email' => $userA->email,
            'exp' => time() + 3600,
            'nbf' => time() - 10,
            'iat' => time(),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$jwt)
            ->getJson('/api/me/tasks');

        $response->assertOk();
        $response->assertJsonPath('user.email', $userA->email);
        $response->assertJsonCount(1, 'tasks');
        $response->assertJsonPath('tasks.0.id', $instance->id);
        $response->assertJsonMissingPath('tasks.0.user_id');
    }

    public function test_rejects_unsigned_token_when_jwks_required(): void
    {
        [$userA] = $this->seedAssignedTask();

        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'none', 'typ' => 'JWT'])), '+/', '-_'), '=');
        $payload = rtrim(strtr(base64_encode(json_encode([
            'aud' => $this->audience,
            'iss' => $this->issuer,
            'tid' => $this->tenantId,
            'email' => $userA->email,
            'exp' => time() + 3600,
        ])), '+/', '-_'), '=');

        $response = $this->withHeader('Authorization', 'Bearer '.$header.'.'.$payload.'.')
            ->getJson('/api/me/tasks');

        $response->assertUnauthorized();
    }

    public function test_rejects_wrong_audience(): void
    {
        [$userA] = $this->seedAssignedTask();

        $jwt = $this->signJwt([
            'aud' => 'api://wrong-audience',
            'iss' => $this->issuer,
            'tid' => $this->tenantId,
            'email' => $userA->email,
            'exp' => time() + 3600,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$jwt)
            ->getJson('/api/me/tasks')
            ->assertUnauthorized();
    }

    public function test_cors_preflight_allows_configured_sharepoint_origin(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://flcoe.sharepoint.com',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'authorization,content-type',
        ])->options('/api/me/tasks');

        $this->assertContains($response->getStatusCode(), [200, 204]);
        $response->assertHeader('Access-Control-Allow-Origin', 'https://flcoe.sharepoint.com');
        $this->assertStringContainsString('GET', (string) $response->headers->get('Access-Control-Allow-Methods'));
    }

    /**
     * @return array{0: User, 1: TaskInstance}
     */
    private function seedAssignedTask(): array
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create(['name' => 'Completer-jwt']);
        $userA = User::factory()->create(['email' => 'jwt-user@example.com']);

        UserRoleAssignment::query()->create([
            'user_id' => $userA->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $definition = TaskDefinition::query()->create([
            'title' => 'JWT task',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'individual',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);
        $definition->schools()->attach($school->id, ['created_at' => now()]);
        app(TaskMaterializer::class)->materializeDefinition($definition);

        $instance = TaskInstance::query()
            ->where('task_definition_id', $definition->id)
            ->where('school_id', $school->id)
            ->firstOrFail();

        return [$userA, $instance];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function signJwt(array $claims): string
    {
        return JWT::encode($claims, $this->privateKey, 'RS256', 'test-key');
    }

    private function fakeJwks(): void
    {
        $details = openssl_pkey_get_details($this->privateKey);
        $n = rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '=');
        $e = rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '=');

        Http::fake([
            $this->jwksUri => Http::response([
                'keys' => [[
                    'kty' => 'RSA',
                    'kid' => 'test-key',
                    'use' => 'sig',
                    'alg' => 'RS256',
                    'n' => $n,
                    'e' => $e,
                ]],
            ], 200),
        ]);
    }
}
