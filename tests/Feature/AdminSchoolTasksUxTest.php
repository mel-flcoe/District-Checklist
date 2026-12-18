<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Admin\AdminDashboardService;
use App\Services\Tasks\TaskDefinitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminSchoolTasksUxTest extends TestCase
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

    public function test_school_show_lists_open_tasks_sorted_by_due_date_with_past_due_hooks(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));

        $school = School::factory()->create(['name' => 'Task View School']);
        $role = Role::factory()->create();
        $admin = User::factory()->districtManager()->create();

        $future = app(TaskDefinitionService::class)->create([
            'title' => 'Future packet',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-05-01',
            'recurrence' => 'none',
        ], $admin);

        $overdue = app(TaskDefinitionService::class)->create([
            'title' => 'Overdue packet',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $admin);

        TaskInstance::query()
            ->where('task_definition_id', $overdue->id)
            ->update(['due_date' => '2026-03-01']);

        $soon = app(TaskDefinitionService::class)->create([
            'title' => 'Due soon packet',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-15',
            'recurrence' => 'none',
        ], $admin);

        $tasks = app(AdminDashboardService::class)->schoolOpenTasks($school);
        $this->assertSame(
            ['Overdue packet', 'Due soon packet', 'Future packet'],
            $tasks->pluck('title')->all()
        );

        $this->actingAs($admin)
            ->get(route('admin.schools.show', $school))
            ->assertOk()
            ->assertSee('Open tasks')
            ->assertSee('past-due-warning.png', false)
            ->assertSee('dc-past-due-due-date', false)
            ->assertSee('Overdue packet')
            ->assertSee('Due soon packet')
            ->assertSee('Future packet')
            ->assertSee('Mar 01, 2026')
            ->assertSee('Mar 15, 2026')
            ->assertSee('May 01, 2026');

        $this->assertNotNull($future->id);
    }

    public function test_school_print_uses_past_due_icon_and_red_due_date_hooks(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));

        $school = School::factory()->create(['name' => 'Print Hooks School']);
        $role = Role::factory()->create();
        $admin = User::factory()->districtManager()->create();

        $overdue = app(TaskDefinitionService::class)->create([
            'title' => 'Late form',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $admin);

        TaskInstance::query()
            ->where('task_definition_id', $overdue->id)
            ->update(['due_date' => '2026-03-01']);

        $this->actingAs($admin)
            ->get(route('admin.schools.print', $school))
            ->assertOk()
            ->assertSee('past-due-warning.png', false)
            ->assertSee('dc-past-due-due-date', false)
            ->assertSee('Late form');
    }

    public function test_schools_index_bolds_active_school_names_only(): void
    {
        $admin = User::factory()->districtManager()->create();
        $active = School::factory()->create(['name' => 'Active Ridge', 'is_active' => true]);
        $inactive = School::factory()->create(['name' => 'Retired Valley', 'is_active' => false]);

        $html = $this->actingAs($admin)
            ->get(route('admin.schools.index', ['show_inactive' => 1]))
            ->assertOk()
            ->assertSee('Active Ridge')
            ->assertSee('Retired Valley')
            ->getContent();

        $this->assertNotFalse($html);
        $this->assertMatchesRegularExpression(
            '/<a\s[^>]*dc-school-name--active[^>]*>Active Ridge<\/a>/s',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<a\s+class="dc-school-name "\s+href="[^"]+"\s*>Retired Valley<\/a>/s',
            $html
        );

        $this->assertTrue($active->is_active);
        $this->assertFalse($inactive->is_active);
    }

    public function test_district_admin_and_view_land_on_admin_dashboard_after_login(): void
    {
        Http::preventStrayRequests();

        $admin = User::factory()->districtManager()->create([
            'email' => 'admin@example.com',
        ]);

        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken(['email' => 'admin@example.com']),
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-adm'])
            ->get(route('auth.entra.callback', ['state' => 'state-adm', 'code' => 'code']))
            ->assertRedirect(route('admin.dashboard'));

        Http::assertSent(fn (Request $request) => $request->url() === $this->tokenUrl);

        $viewer = User::factory()->create([
            'email' => 'viewer@example.com',
            'is_district_view' => true,
        ]);

        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken(['email' => 'viewer@example.com']),
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-view'])
            ->get(route('auth.entra.callback', ['state' => 'state-view', 'code' => 'code']))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertTrue($viewer->fresh()->is_district_view);
        $this->assertAuthenticated();
    }

    public function test_non_district_user_still_lands_on_home_after_login(): void
    {
        Http::preventStrayRequests();

        User::factory()->create(['email' => 'teacher@example.com']);

        Http::fake([
            $this->tokenUrl => Http::response([
                'id_token' => $this->idToken(['email' => 'teacher@example.com']),
            ]),
        ]);

        $this->withSession(['entra_oauth_state' => 'state-user'])
            ->get(route('auth.entra.callback', ['state' => 'state-user', 'code' => 'code']))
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

        return $header.'.'.$payload.'.';
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
