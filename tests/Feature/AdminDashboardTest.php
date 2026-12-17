<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\Setting;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Admin\AdminDashboardService;
use App\Services\Tasks\TaskDefinitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SettingsFormDefaults;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;
    use SettingsFormDefaults;

    public function test_non_admin_is_forbidden_from_admin_routes(): void
    {
        $user = User::factory()->create(['is_district_admin' => false]);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.schools.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.settings.edit'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_from_admin_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect();
    }

    public function test_school_tiles_are_red_when_past_due_else_green(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));

        $greenSchool = School::factory()->create(['name' => 'Green School', 'sort_order' => 1]);
        $redSchool = School::factory()->create(['name' => 'Red School', 'sort_order' => 2]);
        $role = Role::factory()->create();
        $admin = User::factory()->districtAdmin()->create();

        $soon = app(TaskDefinitionService::class)->create([
            'title' => 'Soon task',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$greenSchool->id],
            'anchor_due_date' => '2026-03-15',
            'recurrence' => 'none',
        ], $admin);

        $late = app(TaskDefinitionService::class)->create([
            'title' => 'Late task',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$redSchool->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $admin);

        TaskInstance::query()
            ->where('task_definition_id', $late->id)
            ->update(['due_date' => '2026-03-01']);

        $tiles = app(AdminDashboardService::class)->schoolTiles();
        $byId = $tiles->keyBy(fn (array $tile) => $tile['school']->id);

        $this->assertSame('green', $byId[$greenSchool->id]['tile_color']);
        $this->assertSame(1, $byId[$greenSchool->id]['due_soon_count']);
        $this->assertSame(0, $byId[$greenSchool->id]['past_due_count']);

        $this->assertSame('red', $byId[$redSchool->id]['tile_color']);
        $this->assertSame(0, $byId[$redSchool->id]['due_soon_count']);
        $this->assertSame(1, $byId[$redSchool->id]['past_due_count']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Green School')
            ->assertSee('Red School')
            ->assertSee('data-tile-color="green"', false)
            ->assertSee('data-tile-color="red"', false)
            ->assertSee('Schools × tasks');
    }

    public function test_admin_crud_smoke_for_school_user_role_assignment_and_task(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->post(route('admin.schools.store'), [
                'name' => 'Harbor High',
                'code' => 'HH',
                'is_active' => '1',
                'sort_order' => 10,
            ])
            ->assertRedirect(route('admin.schools.index'));

        $this->assertDatabaseHas('dc_school', ['name' => 'Harbor High', 'code' => 'HH']);

        $school = School::query()->where('code', 'HH')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name' => 'Principal',
                'scope' => 'school',
                'can_complete_own' => '1',
                'can_view_school_status' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.roles.index'));

        $role = Role::query()->where('name', 'Principal')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'first_name' => 'Pat',
                'last_name' => 'Lee',
                'email' => 'pat.lee@example.com',
                'is_district_admin' => '0',
            ])
            ->assertRedirect();

        $user = User::query()->where('email', 'pat.lee@example.com')->firstOrFail();
        $this->assertFalse($user->is_disabled);
        $this->assertSame('Pat Lee', $user->display_name);

        $this->actingAs($admin)
            ->post(route('admin.assignments.store'), [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'school_id' => $school->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.assignments.index'));

        $this->assertDatabaseHas('dc_user_role_assignment', [
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.tasks.store'), [
                'title' => 'District fire drill',
                'target_role_id' => $role->id,
                'completion_mode' => 'school',
                'school_target_mode' => 'selected_schools',
                'school_ids' => [$school->id],
                'anchor_due_date' => '2026-04-01',
                'recurrence' => 'none',
                'horizon_months' => 3,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.tasks.index'));

        $this->assertDatabaseHas('dc_task_definition', [
            'title' => 'District fire drill',
            'origin' => 'district',
        ]);
        $this->assertDatabaseHas('dc_task_instance', [
            'title_snapshot' => 'District fire drill',
            'school_id' => $school->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect(route('admin.users.index'));

        $this->assertTrue($user->fresh()->is_disabled);
    }

    public function test_print_report_lists_uncompleted_pending_and_past_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));

        $school = School::factory()->create(['name' => 'Print School']);
        $role = Role::factory()->create();
        $admin = User::factory()->districtAdmin()->create();

        $pending = app(TaskDefinitionService::class)->create([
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

        // Completed instance must not appear on the print report.
        $done = app(TaskDefinitionService::class)->create([
            'title' => 'Done packet',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-04-15',
            'recurrence' => 'none',
        ], $admin);
        TaskInstance::query()
            ->where('task_definition_id', $done->id)
            ->update(['instance_status' => 'completed', 'completed_on' => now()]);

        $this->actingAs($admin)
            ->get(route('admin.schools.print', $school))
            ->assertOk()
            ->assertSee('Uncompleted tasks — Print School')
            ->assertSee('Future packet')
            ->assertSee('Overdue packet')
            ->assertDontSee('Done packet');

        // Touch pending definition so it is not unused.
        $this->assertNotNull($pending->id);
    }

    public function test_branding_logo_path_and_upload(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'logo_path' => 'images/custom-logo.svg',
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('images/custom-logo.svg', Setting::getValue('logo_path'));

        $file = UploadedFile::fake()->image('district-logo.png', 120, 40);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'logo_upload' => $file,
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $stored = Setting::getValue('logo_path');
        $this->assertNotNull($stored);
        $this->assertStringStartsWith('storage/branding/', $stored);
        Storage::disk('public')->assertExists(str_replace('storage/', '', $stored));
    }

    public function test_assignment_requires_school_for_school_scoped_role(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $user = User::factory()->create();
        $role = Role::factory()->create(['scope' => 'school']);

        $this->actingAs($admin)
            ->from(route('admin.assignments.create'))
            ->post(route('admin.assignments.store'), [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'school_id' => null,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.assignments.create'))
            ->assertSessionHasErrors('school_id');

        $this->assertDatabaseCount('dc_user_role_assignment', 0);
        $this->assertNull(UserRoleAssignment::query()->first());
    }
}
