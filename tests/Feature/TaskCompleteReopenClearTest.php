<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskCompletionService;
use App\Services\Tasks\TaskDefinitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCompleteReopenClearTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_requires_confirmation_param(): void
    {
        [$user, $instance] = $this->seedCompletableSchoolTask();

        $this->actingAs($user)
            ->from(route('school.my-tasks'))
            ->post(route('school.tasks.complete', $instance), [])
            ->assertRedirect(route('school.my-tasks'))
            ->assertSessionHasErrors('confirmed');

        $this->assertSame('open', $instance->fresh()->instance_status);
    }

    public function test_complete_with_confirmation_marks_task_complete(): void
    {
        [$user, $instance] = $this->seedCompletableSchoolTask();

        $this->actingAs($user)
            ->from(route('school.my-tasks'))
            ->post(route('school.tasks.complete', $instance), ['confirmed' => '1'])
            ->assertRedirect(route('school.my-tasks'))
            ->assertSessionHas('status');

        $this->assertSame('completed', $instance->fresh()->instance_status);
        $this->assertDatabaseHas('dc_task_completion', [
            'task_instance_id' => $instance->id,
            'completed_by_id' => $user->id,
        ]);
    }

    public function test_my_tasks_lists_completed_and_reopen_restores_open(): void
    {
        [$user, $instance] = $this->seedCompletableSchoolTask('Packet due');

        app(TaskCompletionService::class)->complete($instance, $user);

        $this->actingAs($user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Completed', false)
            ->assertSee('Packet due', false)
            ->assertSee('Mark not completed', false)
            ->assertSee('name="confirmed"', false);

        $this->actingAs($user)
            ->from(route('school.my-tasks'))
            ->post(route('school.tasks.reopen', $instance), [])
            ->assertRedirect(route('school.my-tasks'))
            ->assertSessionHasErrors('confirmed');

        $this->actingAs($user)
            ->from(route('school.my-tasks'))
            ->post(route('school.tasks.reopen', $instance), ['confirmed' => '1'])
            ->assertRedirect(route('school.my-tasks'))
            ->assertSessionHas('status');

        $fresh = $instance->fresh();
        $this->assertSame('open', $fresh->instance_status);
        $this->assertNull($fresh->completed_on);
        $this->assertDatabaseMissing('dc_task_completion', [
            'task_instance_id' => $instance->id,
        ]);
    }

    public function test_homepage_complete_form_includes_confirm_hook(): void
    {
        [$user, $instance] = $this->seedCompletableSchoolTask('Home complete me');

        $html = $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Home complete me', false)
            ->getContent();

        $this->assertStringContainsString('onsubmit="return confirm(', $html);
        $this->assertStringContainsString('name="confirmed"', $html);
        $this->assertStringContainsString((string) $instance->id, $html);
    }

    public function test_soft_clear_cancels_matching_instances_and_keeps_completions(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $schoolA = School::factory()->create(['name' => 'Alpha']);
        $schoolB = School::factory()->create(['name' => 'Beta']);
        $role = Role::factory()->create();
        $manager = User::factory()->districtManager()->create();

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Clear Soft Target',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$schoolA->id, $schoolB->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $manager);

        $instanceA = TaskInstance::query()
            ->where('task_definition_id', $definition->id)
            ->where('school_id', $schoolA->id)
            ->firstOrFail();
        $instanceB = TaskInstance::query()
            ->where('task_definition_id', $definition->id)
            ->where('school_id', $schoolB->id)
            ->firstOrFail();

        app(TaskCompletionService::class)->complete($instanceA, $manager);

        $this->actingAs($manager)
            ->from(route('admin.tasks.edit', $definition))
            ->post(route('admin.tasks.instances.clear', $definition), [
                'school_scope' => 'selected',
                'school_ids' => [$schoolA->id],
                'instance_status_scope' => 'completed',
                'delete_mode' => 'soft',
                'confirm_title' => 'Clear Soft Target',
                'confirmed' => '1',
            ])
            ->assertRedirect(route('admin.tasks.edit', $definition))
            ->assertSessionHas('status');

        $this->assertSame('cancelled', $instanceA->fresh()->instance_status);
        $this->assertSame('open', $instanceB->fresh()->instance_status);
        $this->assertDatabaseHas('dc_task_completion', [
            'task_instance_id' => $instanceA->id,
        ]);
    }

    public function test_hard_clear_deletes_instances_and_allows_rematerialize(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create();
        $manager = User::factory()->districtManager()->create();

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Hard Clear Target',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $manager);

        $instance = TaskInstance::query()
            ->where('task_definition_id', $definition->id)
            ->firstOrFail();

        app(TaskCompletionService::class)->complete($instance, $manager);
        $this->assertDatabaseCount('dc_task_instance', 1);
        $this->assertDatabaseCount('dc_task_completion', 1);

        $this->actingAs($manager)
            ->post(route('admin.tasks.instances.clear', $definition), [
                'school_scope' => 'all',
                'instance_status_scope' => 'both',
                'delete_mode' => 'hard',
                'confirm_title' => 'Hard Clear Target',
                'confirmed' => '1',
            ])
            ->assertRedirect(route('admin.tasks.edit', $definition));

        $this->assertDatabaseCount('dc_task_instance', 0);
        $this->assertDatabaseCount('dc_task_completion', 0);

        $this->artisan('dc:materialize-tasks')->assertSuccessful();
        $this->assertDatabaseCount('dc_task_instance', 1);
        $this->assertDatabaseHas('dc_task_instance', [
            'task_definition_id' => $definition->id,
            'school_id' => $school->id,
            'instance_status' => 'open',
        ]);
    }

    public function test_clear_requires_matching_task_title(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create();
        $manager = User::factory()->districtManager()->create();

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Exact Title',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $manager);

        $this->actingAs($manager)
            ->from(route('admin.tasks.edit', $definition))
            ->post(route('admin.tasks.instances.clear', $definition), [
                'school_scope' => 'all',
                'instance_status_scope' => 'both',
                'delete_mode' => 'soft',
                'confirm_title' => 'Wrong Title',
                'confirmed' => '1',
            ])
            ->assertRedirect(route('admin.tasks.edit', $definition))
            ->assertSessionHasErrors('confirm_title');

        $this->assertDatabaseHas('dc_task_instance', [
            'task_definition_id' => $definition->id,
            'instance_status' => 'open',
        ]);
    }

    public function test_district_view_cannot_clear_instances(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create();
        $manager = User::factory()->districtManager()->create();
        $viewer = User::factory()->districtView()->create();

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'View Blocked Clear',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $manager);

        $this->actingAs($viewer)
            ->post(route('admin.tasks.instances.clear', $definition), [
                'school_scope' => 'all',
                'instance_status_scope' => 'both',
                'delete_mode' => 'soft',
                'confirm_title' => 'View Blocked Clear',
                'confirmed' => '1',
            ])
            ->assertForbidden();
    }

    public function test_edit_form_shows_clear_instances_controls_for_managers(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create();
        $manager = User::factory()->districtManager()->create();

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Dialog Task',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $manager);

        $this->actingAs($manager)
            ->get(route('admin.tasks.edit', $definition))
            ->assertOk()
            ->assertSee('Delete / clear instances', false)
            ->assertSee('dc-clear-instances-dialog', false)
            ->assertSee(route('admin.tasks.instances.clear', $definition), false);
    }

    /**
     * @return array{0: User, 1: TaskInstance}
     */
    private function seedCompletableSchoolTask(string $title = 'Do the thing'): array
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

        $definition = app(TaskDefinitionService::class)->create([
            'title' => $title,
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], User::factory()->districtManager()->create());

        $instance = TaskInstance::query()
            ->where('task_definition_id', $definition->id)
            ->where('school_id', $school->id)
            ->firstOrFail();

        return [$user, $instance];
    }
}
