<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HelpDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private string $tokenUrl = 'https://login.microsoftonline.com/test/oauth2/v2.0/token';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'entra.token_url' => $this->tokenUrl,
            'entra.authorize_url' => 'https://login.microsoftonline.com/test/oauth2/v2.0/authorize',
            'entra.client_id' => 'district-checklist-client',
            'entra.client_secret' => 'test-secret',
            'entra.redirect_uri' => 'http://localhost/auth/entra/callback',
            'entra.scopes' => ['openid', 'profile', 'email', 'offline_access'],
        ]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function helpRoutes(): array
    {
        return [
            'help home' => ['help.index'],
            'school staff' => ['help.school-staff'],
            'school managers' => ['help.school-managers'],
            'district users' => ['help.district'],
        ];
    }

    #[DataProvider('helpRoutes')]
    public function test_guest_cannot_open_help(string $routeName): void
    {
        $this->get(route($routeName))
            ->assertRedirect(route('login'));
    }

    public function test_guest_home_does_not_show_help_link(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('>Help</a>', false);
    }

    public function test_signed_in_school_staff_can_open_help_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Help', false)
            ->assertSee(route('help.index'), false)
            ->assertDontSee('How District Checklist works', false);

        $this->actingAs($user)
            ->get(route('help.index'))
            ->assertOk()
            ->assertSee('School staff', false)
            ->assertSee('School managers', false)
            ->assertSee('District users', false);

        $this->actingAs($user)
            ->get(route('help.school-staff'))
            ->assertOk()
            ->assertSee('Sign in with Microsoft', false)
            ->assertSee('school-mode task', false)
            ->assertSee('individual-mode task', false)
            ->assertSee('due today is due soon', false);

        $this->actingAs($user)
            ->get(route('help.school-managers'))
            ->assertOk()
            ->assertSee('Only schools I manage', false)
            ->assertSee('District View manager', false);

        $this->actingAs($user)
            ->get(route('help.district'))
            ->assertOk()
            ->assertSee('District Manager', false)
            ->assertSee('District View', false)
            ->assertSee('District Admin', false)
            ->assertSee('Import/Export', false)
            ->assertSee('dc-table--stack', false);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function districtFlags(): array
    {
        return [
            'district view' => ['districtView'],
            'district manager' => ['districtManager'],
            'district admin' => ['districtAdmin'],
        ];
    }

    #[DataProvider('districtFlags')]
    public function test_district_user_sees_program_overview_after_sign_in(string $factoryState): void
    {
        Http::preventStrayRequests();

        $school = School::factory()->create(['name' => 'Harbor High']);
        $user = User::factory()->{$factoryState}()->create([
            'email' => 'district.user@example.com',
        ]);

        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken(['email' => 'district.user@example.com']),
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-help'])
            ->get(route('auth.entra.callback', [
                'state' => 'state-help',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('How District Checklist works', false)
            ->assertSee('school-mode task', false)
            ->assertSee('individual-mode task', false)
            ->assertSee('Due soon', false)
            ->assertSee('Past due', false)
            ->assertSee('Read the full district Help page', false)
            ->assertSee(route('help.district'), false)
            ->assertSee('Harbor High', false)
            ->assertSee('Due ≤7 days', false)
            ->assertSee('Help', false);

        Http::assertSent(fn (Request $request) => $request->url() === $this->tokenUrl);
        $this->assertTrue($school->is_active);
    }

    public function test_school_staff_still_lands_on_home_after_sign_in(): void
    {
        Http::preventStrayRequests();

        User::factory()->create(['email' => 'teacher@example.com']);

        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken(['email' => 'teacher@example.com']),
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-staff'])
            ->get(route('auth.entra.callback', [
                'state' => 'state-staff',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('home'));
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function idToken(array $claims): string
    {
        $header = $this->base64Url(json_encode(['alg' => 'none', 'typ' => 'JWT']));
        $payload = $this->base64Url(json_encode(array_merge([
            'iss' => 'https://login.microsoftonline.com/test/v2.0',
            'aud' => 'district-checklist-client',
            'exp' => time() + 3600,
            'iat' => time(),
        ], $claims)));

        return $header.'.'.$payload.'.signature';
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
