<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminInactiveListToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_index_hides_disabled_users_by_default(): void
    {
        $admin = User::factory()->districtManager()->create([
            'first_name' => 'Active',
            'last_name' => 'Admin',
            'display_name' => 'Active Admin',
        ]);
        User::factory()->disabled()->create([
            'first_name' => 'Disabled',
            'last_name' => 'Dana',
            'display_name' => 'Disabled Dana',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Show inactive users')
            ->assertSee('Active')
            ->assertSee('Admin')
            ->assertDontSee('Dana');
    }

    public function test_users_index_hides_disabled_users_when_toggle_is_off(): void
    {
        $admin = User::factory()->districtManager()->create([
            'first_name' => 'Active',
            'last_name' => 'Admin',
            'display_name' => 'Active Admin',
        ]);
        User::factory()->disabled()->create([
            'first_name' => 'Disabled',
            'last_name' => 'Dana',
            'display_name' => 'Disabled Dana',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['show_inactive' => 0]))
            ->assertOk()
            ->assertSee('Show inactive users')
            ->assertSee('Active')
            ->assertSee('Admin')
            ->assertDontSee('Dana');
    }

    public function test_users_index_shows_disabled_users_when_toggle_is_on(): void
    {
        $admin = User::factory()->districtManager()->create([
            'first_name' => 'Active',
            'last_name' => 'Admin',
            'display_name' => 'Active Admin',
        ]);
        User::factory()->disabled()->create([
            'first_name' => 'Disabled',
            'last_name' => 'Dana',
            'display_name' => 'Disabled Dana',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['show_inactive' => 1]))
            ->assertOk()
            ->assertSee('Active')
            ->assertSee('Admin')
            ->assertSee('Disabled')
            ->assertSee('Dana');
    }

    public function test_schools_index_hides_inactive_schools_by_default(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['name' => 'Harbor High']);
        School::factory()->inactive()->create(['name' => 'Closed Campus']);

        $this->actingAs($admin)
            ->get(route('admin.schools.index'))
            ->assertOk()
            ->assertSee('Show inactive schools')
            ->assertSee('Harbor High')
            ->assertDontSee('Closed Campus');
    }

    public function test_schools_index_hides_inactive_schools_when_toggle_is_off(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['name' => 'Harbor High']);
        School::factory()->inactive()->create(['name' => 'Closed Campus']);

        $this->actingAs($admin)
            ->get(route('admin.schools.index', ['show_inactive' => 0]))
            ->assertOk()
            ->assertSee('Harbor High')
            ->assertDontSee('Closed Campus');
    }

    public function test_schools_index_shows_inactive_schools_when_toggle_is_on(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['name' => 'Harbor High']);
        School::factory()->inactive()->create(['name' => 'Closed Campus']);

        $this->actingAs($admin)
            ->get(route('admin.schools.index', ['show_inactive' => 1]))
            ->assertOk()
            ->assertSee('Harbor High')
            ->assertSee('Closed Campus');
    }

    public function test_assignments_index_hides_inactive_assignments_by_default(): void
    {
        $admin = User::factory()->districtManager()->create();
        $this->createAssignments();

        $this->actingAs($admin)
            ->get(route('admin.assignments.index'))
            ->assertOk()
            ->assertSee('Show inactive role assignments')
            ->assertSee('Active Avery')
            ->assertDontSee('Inactive Riley');
    }

    public function test_assignments_index_hides_inactive_assignments_when_toggle_is_off(): void
    {
        $admin = User::factory()->districtManager()->create();
        $this->createAssignments();

        $this->actingAs($admin)
            ->get(route('admin.assignments.index', ['show_inactive' => 0]))
            ->assertOk()
            ->assertSee('Active Avery')
            ->assertDontSee('Inactive Riley');
    }

    public function test_assignments_index_shows_inactive_assignments_when_toggle_is_on(): void
    {
        $admin = User::factory()->districtManager()->create();
        $this->createAssignments();

        $this->actingAs($admin)
            ->get(route('admin.assignments.index', ['show_inactive' => 1]))
            ->assertOk()
            ->assertSee('Active Avery')
            ->assertSee('Inactive Riley');
    }

    public function test_tasks_index_hides_inactive_tasks_by_default(): void
    {
        $admin = User::factory()->districtManager()->create();
        $this->createTaskDefinitions();

        $this->actingAs($admin)
            ->get(route('admin.tasks.index'))
            ->assertOk()
            ->assertSee('Show inactive tasks')
            ->assertSee('Active fire drill')
            ->assertDontSee('Retired packet');
    }

    public function test_tasks_index_hides_inactive_tasks_when_toggle_is_off(): void
    {
        $admin = User::factory()->districtManager()->create();
        $this->createTaskDefinitions();

        $this->actingAs($admin)
            ->get(route('admin.tasks.index', ['show_inactive' => 0]))
            ->assertOk()
            ->assertSee('Active fire drill')
            ->assertDontSee('Retired packet');
    }

    public function test_tasks_index_shows_inactive_tasks_when_toggle_is_on(): void
    {
        $admin = User::factory()->districtManager()->create();
        $this->createTaskDefinitions();

        $this->actingAs($admin)
            ->get(route('admin.tasks.index', ['show_inactive' => 1]))
            ->assertOk()
            ->assertSee('Active fire drill')
            ->assertSee('Retired packet');
    }

    /**
     * @return array{0: UserRoleAssignment, 1: UserRoleAssignment}
     */
    private function createAssignments(): array
    {
        $school = School::factory()->create();
        $role = Role::factory()->create();
        $activeUser = User::factory()->create(['display_name' => 'Active Avery']);
        $inactiveUser = User::factory()->create(['display_name' => 'Inactive Riley']);

        $active = UserRoleAssignment::query()->create([
            'user_id' => $activeUser->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $inactive = UserRoleAssignment::query()->create([
            'user_id' => $inactiveUser->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => false,
        ]);

        return [$active, $inactive];
    }

    /**
     * @return array{0: TaskDefinition, 1: TaskDefinition}
     */
    private function createTaskDefinitions(): array
    {
        $role = Role::factory()->create();

        $active = TaskDefinition::query()->create([
            'title' => 'Active fire drill',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'all_schools',
            'anchor_due_date' => '2026-04-01',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);

        $inactive = TaskDefinition::query()->create([
            'title' => 'Retired packet',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'all_schools',
            'anchor_due_date' => '2026-04-01',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => false,
        ]);

        return [$active, $inactive];
    }
}
