<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EntraOidcLoginTest extends TestCase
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

    public function test_login_updates_title_when_entra_job_title_differs(): void
    {
        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'title' => 'Teacher',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken([
                    'email' => 'pat.lee@example.com',
                    'given_name' => 'Pat',
                    'family_name' => 'Lee',
                    'name' => 'Pat Lee',
                    'jobTitle' => 'Principal',
                ]),
                'access_token' => 'graph-access-token',
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-1'])
            ->get(route('auth.entra.callback', [
                'state' => 'state-1',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Principal', $user->fresh()->title);
        Http::assertSentCount(1);
    }

    public function test_login_leaves_title_unchanged_when_entra_job_title_matches(): void
    {
        $this->freezeTime();

        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'first_name' => 'Pat',
            'last_name' => 'Lee',
            'display_name' => 'Pat Lee',
            'title' => 'Principal',
        ]);
        $updatedAt = $user->fresh()->updated_at;

        $this->travel(1)->minutes();

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken([
                    'email' => 'pat.lee@example.com',
                    'given_name' => 'Pat',
                    'family_name' => 'Lee',
                    'name' => 'Pat Lee',
                    'jobTitle' => 'Principal',
                ]),
                'access_token' => 'graph-access-token',
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-2'])
            ->get(route('auth.entra.callback', [
                'state' => 'state-2',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('home'));

        $fresh = $user->fresh();
        $this->assertSame('Principal', $fresh->title);
        $this->assertTrue($updatedAt->equalTo($fresh->updated_at));
        Http::assertSentCount(1);
    }

    public function test_login_leaves_title_unchanged_when_entra_sends_no_title(): void
    {
        $this->freezeTime();

        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'title' => 'Teacher',
        ]);
        $updatedAt = $user->fresh()->updated_at;

        $this->travel(1)->minutes();

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken([
                    'email' => 'pat.lee@example.com',
                ]),
                'access_token' => 'graph-access-token',
            ]),
            'https://graph.microsoft.com/v1.0/me*' => Http::response([
                'jobTitle' => null,
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-3'])
            ->get(route('auth.entra.callback', [
                'state' => 'state-3',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('home'));

        $fresh = $user->fresh();
        $this->assertSame('Teacher', $fresh->title);
        $this->assertTrue($updatedAt->equalTo($fresh->updated_at));
        Http::assertSent(fn (Request $request) => $request->url() === $this->tokenUrl);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://graph.microsoft.com/v1.0/me'));
    }

    public function test_login_updates_title_from_graph_job_title_when_id_token_omits_it(): void
    {
        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'title' => 'Teacher',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken([
                    'email' => 'pat.lee@example.com',
                ]),
                'access_token' => 'graph-access-token',
            ]),
            'https://graph.microsoft.com/v1.0/me*' => Http::response([
                'jobTitle' => 'Assistant Principal',
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-4'])
            ->get(route('auth.entra.callback', [
                'state' => 'state-4',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('home'));

        $this->assertSame('Assistant Principal', $user->fresh()->title);
    }

    public function test_repeat_login_updates_title_from_graph_when_entra_session_is_still_active(): void
    {
        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'title' => 'Teacher',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::sequence()
                ->push([
                    'id_token' => $this->idToken([
                        'email' => 'pat.lee@example.com',
                    ]),
                    'access_token' => 'silent-sso-access-token',
                ])
                ->push([
                    'id_token' => $this->idToken([
                        'email' => 'pat.lee@example.com',
                    ]),
                    'access_token' => 'silent-sso-access-token',
                ]),
            'https://graph.microsoft.com/v1.0/me*' => Http::sequence()
                ->push(['jobTitle' => 'Teacher'])
                ->push(['jobTitle' => 'Principal']),
        ]);

        $this->withSession(['entra_oauth_state' => 'silent-1'])
            ->get(route('auth.entra.callback', [
                'state' => 'silent-1',
                'code' => 'silent-code-1',
            ]))
            ->assertRedirect(route('home'));

        $this->assertSame('Teacher', $user->fresh()->title);

        $this->post(route('auth.logout'))
            ->assertRedirect(route('home'));
        $this->assertGuest();

        $this->get(route('auth.entra.redirect'))
            ->assertRedirect();

        $this->withSession(['entra_oauth_state' => 'silent-2'])
            ->get(route('auth.entra.callback', [
                'state' => 'silent-2',
                'code' => 'silent-code-2',
            ]))
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Principal', $user->fresh()->title);
        Http::assertSent(function (Request $request) {
            return $request->url() === $this->tokenUrl
                && str_contains((string) $request['scope'], 'User.Read');
        });
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://graph.microsoft.com/v1.0/me'));
    }

    public function test_login_updates_names_when_entra_name_claims_differ(): void
    {
        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'first_name' => 'Patricia',
            'last_name' => 'Leigh',
            'display_name' => 'Pat Leigh',
            'title' => 'Teacher',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken([
                    'email' => 'pat.lee@example.com',
                    'given_name' => 'Pat',
                    'family_name' => 'Lee',
                    'name' => 'Pat Lee',
                    'jobTitle' => 'Principal',
                ]),
                'access_token' => 'graph-access-token',
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'names-1'])
            ->get(route('auth.entra.callback', [
                'state' => 'names-1',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('home'));

        $fresh = $user->fresh();
        $this->assertSame('Pat', $fresh->first_name);
        $this->assertSame('Lee', $fresh->last_name);
        $this->assertSame('Pat Lee', $fresh->display_name);
        $this->assertSame('Principal', $fresh->title);
        $this->assertFalse(Schema::hasColumn('dc_user', 'entra_object_id'));
        Http::assertSentCount(1);
    }

    public function test_login_leaves_omitted_name_fields_unchanged(): void
    {
        $this->freezeTime();

        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'first_name' => 'Patricia',
            'last_name' => 'Leigh',
            'display_name' => 'Pat Leigh',
            'title' => 'Teacher',
        ]);
        $updatedAt = $user->fresh()->updated_at;

        $this->travel(1)->minutes();

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken([
                    'email' => 'pat.lee@example.com',
                    'given_name' => 'Pat',
                    'jobTitle' => 'Teacher',
                ]),
                'access_token' => 'graph-access-token',
            ]),
            'https://graph.microsoft.com/v1.0/me*' => Http::response([
                'givenName' => null,
                'surname' => null,
                'displayName' => null,
                'jobTitle' => null,
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'names-2'])
            ->get(route('auth.entra.callback', [
                'state' => 'names-2',
                'code' => 'auth-code',
            ]))
            ->assertRedirect(route('home'));

        $fresh = $user->fresh();
        $this->assertSame('Pat', $fresh->first_name);
        $this->assertSame('Leigh', $fresh->last_name);
        $this->assertSame('Pat Leigh', $fresh->display_name);
        $this->assertSame('Teacher', $fresh->title);
        $this->assertFalse($updatedAt->equalTo($fresh->updated_at));
    }

    public function test_repeat_login_updates_names_from_graph_when_entra_session_is_still_active(): void
    {
        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'first_name' => 'Patricia',
            'last_name' => 'Leigh',
            'display_name' => 'Pat Leigh',
            'title' => 'Teacher',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            $this->tokenUrl => Http::sequence()
                ->push([
                    'id_token' => $this->idToken([
                        'email' => 'pat.lee@example.com',
                    ]),
                    'access_token' => 'silent-sso-access-token',
                ])
                ->push([
                    'id_token' => $this->idToken([
                        'email' => 'pat.lee@example.com',
                    ]),
                    'access_token' => 'silent-sso-access-token',
                ]),
            'https://graph.microsoft.com/v1.0/me*' => Http::sequence()
                ->push([
                    'givenName' => 'Patricia',
                    'surname' => 'Leigh',
                    'displayName' => 'Pat Leigh',
                    'jobTitle' => 'Teacher',
                ])
                ->push([
                    'givenName' => 'Pat',
                    'surname' => 'Lee',
                    'displayName' => 'Pat Lee',
                    'jobTitle' => 'Principal',
                ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'silent-names-1'])
            ->get(route('auth.entra.callback', [
                'state' => 'silent-names-1',
                'code' => 'silent-code-1',
            ]))
            ->assertRedirect(route('home'));

        $this->assertSame('Patricia', $user->fresh()->first_name);

        $this->post(route('auth.logout'))
            ->assertRedirect(route('home'));
        $this->assertGuest();

        $this->get(route('auth.entra.redirect'))
            ->assertRedirect();

        $this->withSession(['entra_oauth_state' => 'silent-names-2'])
            ->get(route('auth.entra.callback', [
                'state' => 'silent-names-2',
                'code' => 'silent-code-2',
            ]))
            ->assertRedirect(route('home'));

        $fresh = $user->fresh();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Pat', $fresh->first_name);
        $this->assertSame('Lee', $fresh->last_name);
        $this->assertSame('Pat Lee', $fresh->display_name);
        $this->assertSame('Principal', $fresh->title);
        Http::assertSent(function (Request $request) {
            return $request->url() === $this->tokenUrl
                && str_contains((string) $request['scope'], 'User.Read');
        });
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://graph.microsoft.com/v1.0/me'));
    }

    public function test_login_redirect_requests_graph_user_read_for_silent_sso(): void
    {
        $response = $this->get(route('auth.entra.redirect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('User.Read', urldecode($location));
        $this->assertStringContainsString('openid', urldecode($location));
    }

    public function test_users_index_shows_title(): void
    {
        $admin = User::factory()->districtManager()->create([
            'display_name' => 'Pat Admin',
            'title' => 'District Administrator',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Title')
            ->assertSee('District Administrator');
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function idToken(array $claims): string
    {
        $header = $this->base64Url(json_encode(['alg' => 'none', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $this->base64Url(json_encode($claims, JSON_THROW_ON_ERROR));

        return $header.'.'.$payload.'.sig';
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
