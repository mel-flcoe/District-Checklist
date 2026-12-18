<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskDefinitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_school_routes(): void
    {
        $this->get(route('school.my-tasks'))->assertRedirect();
        $this->get(route('school.status'))->assertRedirect();
        $this->get(route('school.tasks.create'))->assertRedirect();
    }

    public function test_completer_sees_my_tasks_but_not_create(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create(['name' => 'Completer']);
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        app(TaskDefinitionService::class)->create([
            'title' => 'Do the thing',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], User::factory()->districtManager()->create());

        $this->actingAs($user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Do the thing')
            ->assertDontSee('Create school task', false);

        $this->actingAs($user)
            ->get(route('school.tasks.create'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('school.status'))
            ->assertForbidden();
    }

    public function test_viewer_can_open_school_status_with_past_due_styling(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));

        $school = School::factory()->create(['name' => 'River Elementary']);
        $role = Role::factory()->schoolViewer()->create(['name' => 'Viewer']);
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $admin = User::factory()->districtManager()->create();

        // Create with a future anchor, then backdate the instance due date for past-due UX.
        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Overdue packet',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $admin);

        $definition->instances()->update(['due_date' => '2026-03-01']);

        $this->actingAs($user)
            ->get(route('school.status'))
            ->assertOk()
            ->assertSee('Overdue packet')
            ->assertSee('past due', false)
            ->assertSee('River Elementary');
    }

    public function test_creator_can_submit_school_task_form(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $creatorRole = Role::factory()->schoolTaskCreator()->create(['name' => 'Creator']);
        $targetRole = Role::factory()->create(['name' => 'Completer']);
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $creatorRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('school.tasks.store'), [
                'title' => 'Campus walkthrough',
                'description' => 'Check exits',
                'created_at_school_id' => $school->id,
                'target_role_id' => $targetRole->id,
                'completion_mode' => 'school',
                'anchor_due_date' => '2026-04-15',
                'recurrence' => 'none',
                'horizon_months' => 3,
            ])
            ->assertRedirect(route('school.my-tasks'));

        $this->assertDatabaseHas('dc_task_definition', [
            'title' => 'Campus walkthrough',
            'origin' => 'school',
            'created_at_school_id' => $school->id,
        ]);
        $this->assertDatabaseHas('dc_task_instance', [
            'title_snapshot' => 'Campus walkthrough',
            'school_id' => $school->id,
            'origin' => 'school',
        ]);
    }
}
