<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskCompletion;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskCompletionService;
use App\Services\Tasks\TaskDefinitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompletionUserDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_complete_records_the_completing_user(): void
    {
        [$user, $instance] = $this->seedSchoolTask('Packet due', 'Zelda Completer');

        $this->actingAs($user)
            ->from(route('school.my-tasks'))
            ->post(route('school.tasks.complete', $instance), ['confirmed' => '1'])
            ->assertRedirect(route('school.my-tasks'));

        $this->assertDatabaseHas('dc_task_completion', [
            'task_instance_id' => $instance->id,
            'completion_mode' => 'school',
            'assignee_id' => null,
            'completed_by_id' => $user->id,
        ]);
        $this->assertNotNull(
            TaskCompletion::query()->where('task_instance_id', $instance->id)->value('completed_on')
        );
    }

    public function test_individual_complete_records_the_completing_user(): void
    {
        [$userA, $userB, $instance] = $this->seedIndividualTask('Each person', 'Ira Individual', 'Bea Individual');

        app(TaskCompletionService::class)->complete($instance, $userA);

        $this->assertSame('open', $instance->fresh()->instance_status);
        $this->assertDatabaseHas('dc_task_completion', [
            'task_instance_id' => $instance->id,
            'completion_mode' => 'individual',
            'assignee_id' => $userA->id,
            'completed_by_id' => $userA->id,
        ]);
        $this->assertDatabaseMissing('dc_task_completion', [
            'task_instance_id' => $instance->id,
            'completed_by_id' => $userB->id,
        ]);
    }

    public function test_completed_status_and_user_pages_show_the_completing_user(): void
    {
        [$user, $instance, $school] = $this->seedSchoolTask('Show completer', 'Zelda Completer');
        $viewer = $this->schoolViewer($school);
        $admin = User::factory()->districtAdmin()->create();

        app(TaskCompletionService::class)->complete($instance, $user);

        $this->actingAs($user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Completed by Zelda Completer', false);

        $this->actingAs($user)
            ->get(route('school.tasks.show', $instance))
            ->assertOk()
            ->assertSee('Completed by', false)
            ->assertSee('Zelda Completer', false);

        $this->actingAs($viewer)
            ->get(route('school.status'))
            ->assertOk()
            ->assertSee('Show completer', false)
            ->assertSee('Zelda Completer', false);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('Show completer', false)
            ->assertSee('Zelda Completer', false);
    }

    public function test_individual_completed_views_show_each_completing_user(): void
    {
        [$userA, $userB, $instance, $school] = $this->seedIndividualTask(
            'Team packet',
            'Ira Individual',
            'Bea Individual',
        );
        $viewer = $this->schoolViewer($school);

        $service = app(TaskCompletionService::class);
        $service->complete($instance, $userA);
        $service->complete($instance->fresh(), $userB);

        $this->actingAs($userA)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Ira Individual', false)
            ->assertSee('Bea Individual', false);

        $this->actingAs($viewer)
            ->get(route('school.status'))
            ->assertOk()
            ->assertSee('Ira Individual', false)
            ->assertSee('Bea Individual', false);
    }

    public function test_reopen_clears_the_completion_so_a_later_complete_records_the_new_user(): void
    {
        [$userA, $instance, $school, $role] = $this->seedSchoolTask('Reopen me', 'Zelda Completer');
        $userB = User::factory()->create([
            'display_name' => 'Morgan Marker',
            'first_name' => 'Morgan',
            'last_name' => 'Marker',
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $userB->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $service = app(TaskCompletionService::class);
        $service->complete($instance, $userA);

        $this->actingAs($userA)
            ->from(route('school.my-tasks'))
            ->post(route('school.tasks.reopen', $instance), ['confirmed' => '1'])
            ->assertRedirect(route('school.my-tasks'));

        $this->assertDatabaseMissing('dc_task_completion', [
            'task_instance_id' => $instance->id,
        ]);
        $this->assertSame('open', $instance->fresh()->instance_status);

        $service->complete($instance->fresh(), $userB);

        $this->assertDatabaseHas('dc_task_completion', [
            'task_instance_id' => $instance->id,
            'completed_by_id' => $userB->id,
        ]);
        $this->assertDatabaseMissing('dc_task_completion', [
            'task_instance_id' => $instance->id,
            'completed_by_id' => $userA->id,
        ]);

        $this->actingAs($userB)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Completed by Morgan Marker', false)
            ->assertDontSee('Zelda Completer', false);
    }

    public function test_existing_completion_with_no_stored_user_stays_blank(): void
    {
        [$user, $instance, $school] = $this->seedSchoolTask('Legacy complete', 'Zelda Completer');
        $viewer = $this->schoolViewer($school);
        $admin = User::factory()->districtAdmin()->create();

        $instance->instance_status = 'completed';
        $instance->completed_on = now();
        $instance->save();

        TaskCompletion::query()->create([
            'task_instance_id' => $instance->id,
            'completion_mode' => 'school',
            'assignee_id' => null,
            'completed_by_id' => null,
            'completed_on' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Legacy complete', false)
            ->assertDontSee('Completed by Zelda Completer', false)
            ->assertDontSee('Completed by', false);

        $this->actingAs($user)
            ->get(route('school.tasks.show', $instance))
            ->assertOk()
            ->assertSee('Completed by', false)
            ->assertDontSee('Completed by Zelda Completer', false);

        $status = $this->actingAs($viewer)
            ->get(route('school.status'))
            ->assertOk()
            ->assertSee('Legacy complete', false)
            ->getContent();
        $this->assertStringContainsString('data-label="Completed by"></td>', $status);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertDontSee('Legacy complete', false);
    }

    /**
     * @return array{0: User, 1: TaskInstance, 2: School, 3: Role}
     */
    private function seedSchoolTask(string $title, string $displayName): array
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create(['name' => 'North High']);
        $role = Role::factory()->create(['name' => 'Completer']);
        $user = User::factory()->create([
            'display_name' => $displayName,
            'first_name' => explode(' ', $displayName)[0],
            'last_name' => explode(' ', $displayName)[1] ?? 'User',
        ]);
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

        return [$user, $instance, $school, $role];
    }

    /**
     * @return array{0: User, 1: User, 2: TaskInstance, 3: School}
     */
    private function seedIndividualTask(string $title, string $nameA, string $nameB): array
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create(['name' => 'South High']);
        $role = Role::factory()->create(['name' => 'Individual Completer']);
        $userA = User::factory()->create([
            'display_name' => $nameA,
            'first_name' => explode(' ', $nameA)[0],
            'last_name' => explode(' ', $nameA)[1] ?? 'User',
        ]);
        $userB = User::factory()->create([
            'display_name' => $nameB,
            'first_name' => explode(' ', $nameB)[0],
            'last_name' => explode(' ', $nameB)[1] ?? 'User',
        ]);

        foreach ([$userA, $userB] as $user) {
            UserRoleAssignment::query()->create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'school_id' => $school->id,
                'is_active' => true,
            ]);
        }

        $definition = app(TaskDefinitionService::class)->create([
            'title' => $title,
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'individual',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], User::factory()->districtManager()->create());

        $instance = TaskInstance::query()
            ->where('task_definition_id', $definition->id)
            ->where('school_id', $school->id)
            ->firstOrFail();

        return [$userA, $userB, $instance, $school];
    }

    private function schoolViewer(School $school): User
    {
        $role = Role::factory()->schoolViewer()->create(['name' => 'Viewer '.$school->id]);
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        return $user;
    }
}
