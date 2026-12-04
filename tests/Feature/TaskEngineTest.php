<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskCompletionService;
use App\Services\Tasks\TaskDefinitionService;
use App\Services\Tasks\TaskDisplayStatus;
use App\Services\Tasks\TaskMaterializer;
use App\Services\Tasks\TaskQueryService;
use App\Services\Tasks\UserAuthorization;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_materializer_creates_once_instances_for_selected_schools(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $schoolA = School::factory()->create(['name' => 'Alpha', 'code' => 'A1']);
        $schoolB = School::factory()->create(['name' => 'Beta', 'code' => 'B1']);
        School::factory()->create(['name' => 'Gamma', 'code' => 'C1']); // not targeted
        $role = Role::factory()->create(['name' => 'Completer']);

        $definition = TaskDefinition::query()->create([
            'title' => 'Fire drill',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-03-15',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);
        $definition->schools()->attach([
            $schoolA->id => ['created_at' => now()],
            $schoolB->id => ['created_at' => now()],
        ]);

        $created = app(TaskMaterializer::class)->materializeDefinition($definition);

        $this->assertSame(2, $created);
        $this->assertDatabaseCount('dc_task_instance', 2);
        $this->assertDatabaseHas('dc_task_instance', [
            'task_definition_id' => $definition->id,
            'school_id' => $schoolA->id,
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'school',
            'title_snapshot' => 'Fire drill',
            'instance_status' => 'open',
        ]);
        $due = TaskInstance::query()->where('school_id', $schoolA->id)->first()->due_date;
        $this->assertSame('2026-03-15', $due->toDateString());

        // Idempotent
        $this->assertSame(0, app(TaskMaterializer::class)->materializeDefinition($definition));
        $this->assertDatabaseCount('dc_task_instance', 2);
    }

    public function test_materializer_fixed_calendar_monthly_and_yearly(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-10', 'America/New_York'));
        $school = School::factory()->create();
        $role = Role::factory()->create();

        $monthly = TaskDefinition::query()->create([
            'title' => 'Monthly report',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'all_schools',
            'anchor_due_date' => '2026-01-15',
            'recurrence' => 'monthly',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);

        $materializer = app(TaskMaterializer::class);
        $this->assertSame(3, $materializer->materializeDefinition($monthly));

        $keys = TaskInstance::query()
            ->where('task_definition_id', $monthly->id)
            ->orderBy('period_key')
            ->pluck('period_key')
            ->all();
        $this->assertSame(['2026-01', '2026-02', '2026-03'], $keys);

        $yearly = TaskDefinition::query()->create([
            'title' => 'Annual audit',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-06-01',
            'recurrence' => 'yearly',
            'recurrence_end_date' => null,
            'horizon_months' => 18,
            'is_active' => true,
        ]);
        $yearly->schools()->attach($school->id, ['created_at' => now()]);

        $this->assertSame(2, $materializer->materializeDefinition($yearly));
        $years = TaskInstance::query()
            ->where('task_definition_id', $yearly->id)
            ->orderBy('period_key')
            ->pluck('period_key')
            ->all();
        $this->assertSame(['2026', '2027'], $years);
    }

    public function test_school_completion_mode_clears_instance_for_school(): void
    {
        [$school, $role, $userA, $userB, $instance] = $this->seedOpenInstance('school');

        $service = app(TaskCompletionService::class);
        $service->complete($instance, $userA);

        $instance->refresh();
        $this->assertSame('completed', $instance->instance_status);
        $this->assertNotNull($instance->completed_on);
        $this->assertDatabaseCount('dc_task_completion', 1);
        $this->assertDatabaseHas('dc_task_completion', [
            'task_instance_id' => $instance->id,
            'completion_mode' => 'school',
            'assignee_id' => null,
            'completed_by_id' => $userA->id,
        ]);

        // Second completer is a no-op (already cleared).
        $again = $service->complete($instance->fresh(), $userB);
        $this->assertSame($userA->id, $again->completed_by_id);
        $this->assertDatabaseCount('dc_task_completion', 1);
    }

    public function test_individual_completion_requires_each_assignee(): void
    {
        [$school, $role, $userA, $userB, $instance] = $this->seedOpenInstance('individual');

        $service = app(TaskCompletionService::class);
        $service->complete($instance, $userA);

        $instance->refresh();
        $this->assertSame('open', $instance->instance_status);

        $progress = $service->individualProgress($instance, $userA);
        $this->assertSame(1, $progress['completed']);
        $this->assertSame(2, $progress['required']);
        $this->assertTrue($progress['done_for_user']);

        $service->complete($instance, $userB);
        $instance->refresh();
        $this->assertSame('completed', $instance->instance_status);
        $this->assertDatabaseCount('dc_task_completion', 2);
    }

    public function test_display_status_flags_due_soon_and_past_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));
        $school = School::factory()->create();
        $role = Role::factory()->create();

        $soon = TaskInstance::query()->create([
            'task_definition_id' => $this->makeDefinition($role, $school)->id,
            'school_id' => $school->id,
            'due_date' => '2026-03-15',
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'school',
            'target_role_id' => $role->id,
            'title_snapshot' => 'Soon',
            'instance_status' => 'open',
        ]);

        $late = TaskInstance::query()->create([
            'task_definition_id' => $this->makeDefinition($role, $school)->id,
            'school_id' => $school->id,
            'due_date' => '2026-03-01',
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'school',
            'target_role_id' => $role->id,
            'title_snapshot' => 'Late',
            'instance_status' => 'open',
        ]);

        $this->assertSame(TaskDisplayStatus::DUE_SOON, TaskDisplayStatus::for($soon));
        $this->assertSame(TaskDisplayStatus::PAST_DUE, TaskDisplayStatus::for($late));
    }

    public function test_school_creator_cannot_mutate_district_origin_definition(): void
    {
        $school = School::factory()->create();
        $role = Role::factory()->schoolTaskCreator()->create(['name' => 'Creator']);
        $creator = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $creator->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $definition = $this->makeDefinition($role, $school, origin: 'district');

        $auth = app(UserAuthorization::class);
        $this->assertFalse($auth->canMutateDefinition($creator, $definition));

        $this->expectException(ValidationException::class);
        app(TaskDefinitionService::class)->update($definition, ['title' => 'Hacked'], $creator);
    }

    public function test_school_creator_can_create_school_origin_task(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->schoolTaskCreator()->create(['name' => 'Creator']);
        $completerRole = Role::factory()->create(['name' => 'Completer']);
        $creator = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $creator->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Local checklist',
            'origin' => 'school',
            'created_at_school_id' => $school->id,
            'target_role_id' => $completerRole->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-04-01',
            'recurrence' => 'none',
        ], $creator);

        $this->assertSame('school', $definition->origin);
        $this->assertDatabaseHas('dc_task_instance', [
            'task_definition_id' => $definition->id,
            'school_id' => $school->id,
            'origin' => 'school',
            'period_key' => 'ONCE',
        ]);
    }

    public function test_my_tasks_api_returns_only_assigned_open_tasks(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));
        [$school, $role, $userA, $userB, $instance] = $this->seedOpenInstance('individual');

        // Unrelated open instance at another school — must not appear for userA.
        $otherSchool = School::factory()->create();
        TaskInstance::query()->create([
            'task_definition_id' => $instance->task_definition_id,
            'school_id' => $otherSchool->id,
            'due_date' => '2026-03-20',
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'individual',
            'target_role_id' => $role->id,
            'title_snapshot' => 'Other school',
            'instance_status' => 'open',
        ]);

        $rows = app(TaskQueryService::class)->myCompletableTasks($userA);
        $this->assertCount(1, $rows);
        $this->assertSame($instance->id, $rows->first()->id);

        config(['entra.api.allow_unverified_jwt' => true]);
        $jwt = $this->fakeJwt(['email' => $userA->email]);

        $response = $this->withHeader('Authorization', 'Bearer '.$jwt)
            ->getJson('/api/me/tasks');

        $response->assertOk();
        $response->assertJsonPath('user.email', $userA->email);
        $response->assertJsonCount(1, 'tasks');
        $response->assertJsonPath('tasks.0.id', $instance->id);
        $response->assertJsonPath('tasks.0.can_complete', true);
    }

    public function test_materialize_artisan_command(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));
        $school = School::factory()->create();
        $role = Role::factory()->create();
        $definition = $this->makeDefinition($role, $school);
        $definition->schools()->attach($school->id, ['created_at' => now()]);

        $this->artisan('dc:materialize-tasks')
            ->expectsOutputToContain('Materialized 1 new task instance')
            ->assertSuccessful();

        $this->artisan('dc:materialize-tasks --dry-run')
            ->expectsOutputToContain('Dry run: 1 active definition')
            ->assertSuccessful();
    }

    /**
     * @return array{0: School, 1: Role, 2: User, 3: User, 4: TaskInstance}
     */
    private function seedOpenInstance(string $completionMode): array
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create(['name' => 'Completer-'.$completionMode]);
        $userA = User::factory()->create(['email' => 'a-'.$completionMode.'@example.com']);
        $userB = User::factory()->create(['email' => 'b-'.$completionMode.'@example.com']);

        foreach ([$userA, $userB] as $user) {
            UserRoleAssignment::query()->create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'school_id' => $school->id,
                'is_active' => true,
            ]);
        }

        $definition = $this->makeDefinition($role, $school, completionMode: $completionMode);
        $definition->schools()->attach($school->id, ['created_at' => now()]);
        app(TaskMaterializer::class)->materializeDefinition($definition);

        $instance = TaskInstance::query()
            ->where('task_definition_id', $definition->id)
            ->where('school_id', $school->id)
            ->firstOrFail();

        return [$school, $role, $userA, $userB, $instance];
    }

    private function makeDefinition(
        Role $role,
        School $school,
        string $origin = 'district',
        string $completionMode = 'school',
    ): TaskDefinition {
        return TaskDefinition::query()->create([
            'title' => 'Task '.$origin.' '.$completionMode.' '.uniqid(),
            'description' => null,
            'origin' => $origin,
            'created_at_school_id' => $origin === 'school' ? $school->id : null,
            'target_role_id' => $role->id,
            'completion_mode' => $completionMode,
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function fakeJwt(array $claims): string
    {
        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'none', 'typ' => 'JWT'])), '+/', '-_'), '=');
        $payload = rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=');

        return $header.'.'.$payload.'.';
    }
}
