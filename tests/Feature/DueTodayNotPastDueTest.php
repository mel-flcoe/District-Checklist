<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Admin\AdminDashboardService;
use App\Services\Notifications\DigestAssembler;
use App\Services\Notifications\ReminderDigestService;
use App\Services\Tasks\TaskDisplayStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DueTodayNotPastDueTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_today_is_due_soon_and_yesterday_is_past_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20', 'America/New_York'));

        $school = School::factory()->create();
        $role = Role::factory()->create();
        $dueToday = $this->openInstance('Due today packet', '2026-12-20', $school, $role);
        $dueYesterday = $this->openInstance('Due yesterday packet', '2026-12-19', $school, $role);

        $this->assertSame(TaskDisplayStatus::DUE_SOON, TaskDisplayStatus::for($dueToday));
        $this->assertSame(TaskDisplayStatus::PAST_DUE, TaskDisplayStatus::for($dueYesterday));
        $this->assertFalse(TaskDisplayStatus::isPastDue($dueToday));
        $this->assertTrue(TaskDisplayStatus::isPastDue($dueYesterday));
    }

    public function test_admin_dashboard_counts_due_today_as_due_soon_not_past_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20', 'America/New_York'));

        $todaySchool = School::factory()->create(['name' => 'Due Today School', 'sort_order' => 1]);
        $lateSchool = School::factory()->create(['name' => 'Due Yesterday School', 'sort_order' => 2]);
        $role = Role::factory()->create();
        $admin = User::factory()->districtManager()->create();

        $this->openInstance('Due today packet', '2026-12-20', $todaySchool, $role);
        $this->openInstance('Due yesterday packet', '2026-12-19', $lateSchool, $role);

        $tiles = app(AdminDashboardService::class)->schoolTiles();
        $byId = $tiles->keyBy(fn (array $tile) => $tile['school']->id);

        $this->assertSame('green', $byId[$todaySchool->id]['tile_color']);
        $this->assertSame(1, $byId[$todaySchool->id]['due_soon_count']);
        $this->assertSame(0, $byId[$todaySchool->id]['past_due_count']);

        $this->assertSame('red', $byId[$lateSchool->id]['tile_color']);
        $this->assertSame(0, $byId[$lateSchool->id]['due_soon_count']);
        $this->assertSame(1, $byId[$lateSchool->id]['past_due_count']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Due Today School')
            ->assertSee('Due Yesterday School')
            ->assertSee('data-tile-color="green"', false)
            ->assertSee('data-tile-color="red"', false)
            ->assertSee('badge due_soon', false)
            ->assertSee('badge past_due', false);

        $this->actingAs($admin)
            ->get(route('admin.schools.print', $todaySchool))
            ->assertOk()
            ->assertSee('Due today packet')
            ->assertSee('due soon', false)
            ->assertDontSee('past-due-warning.png', false)
            ->assertDontSee('class="dc-past-due-due-date"', false);

        $this->actingAs($admin)
            ->get(route('admin.schools.show', $todaySchool))
            ->assertOk()
            ->assertSee('Due today packet')
            ->assertSee('due soon', false)
            ->assertDontSee('past-due-warning.png', false)
            ->assertDontSee('class="dc-past-due-due-date"', false);

        $this->actingAs($admin)
            ->get(route('admin.schools.show', $lateSchool))
            ->assertOk()
            ->assertSee('Due yesterday packet')
            ->assertSee('past due', false)
            ->assertSee('past-due-warning.png', false)
            ->assertSee('class="dc-past-due-due-date"', false);
    }

    public function test_user_task_lists_show_due_today_as_due_soon_and_yesterday_as_past_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20', 'America/New_York'));

        $school = School::factory()->create(['name' => 'North High']);
        $role = Role::factory()->schoolViewer()->create();
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $dueToday = $this->openInstance('Due today packet', '2026-12-20', $school, $role);
        $dueYesterday = $this->openInstance('Due yesterday packet', '2026-12-19', $school, $role);

        $this->actingAs($user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Due today packet')
            ->assertSee('Due yesterday packet')
            ->assertSee('due soon', false)
            ->assertSee('past due', false);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Due today packet')
            ->assertSee('due soon', false)
            ->assertSee('Past due tasks need attention', false);

        $this->actingAs($user)
            ->get(route('school.tasks.show', $dueToday))
            ->assertOk()
            ->assertSee('due soon', false)
            ->assertDontSee('past due', false);

        $this->actingAs($user)
            ->get(route('school.tasks.show', $dueYesterday))
            ->assertOk()
            ->assertSee('past due', false);

        $this->actingAs($user)
            ->get(route('school.status'))
            ->assertOk()
            ->assertSee('Due today packet')
            ->assertSee('due soon', false)
            ->assertSee('past due', false);
    }

    public function test_digest_does_not_mark_due_today_as_past_due(): void
    {
        Mail::fake();

        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'America/New_York'));

        $school = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $role = Role::factory()->create();
        $user = User::factory()->create([
            'email' => 'principal@example.org',
            'display_name' => 'Pat Principal',
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $manager = User::factory()->create(['email' => 'manager@example.org']);
        $school->update(['manager_user_id' => $manager->id]);

        $dueToday = $this->openInstance('Due today packet', '2026-12-20', $school, $role);
        $dueToday->load(['targetRole', 'school']);

        $digest = app(DigestAssembler::class)->assembleForUser($user);

        $this->assertNotNull($digest);
        $this->assertFalse($digest['has_past_due']);
        $this->assertFalse(ReminderDigestMail::tasksIncludePastDue([$dueToday], '2026-12-20'));

        $html = (new ReminderDigestMail($user, [$dueToday], [], '2026-12-20', false))->render();
        $this->assertStringNotContainsString('past-due-warning.png', $html);
        $this->assertStringNotContainsString('color:#c62828', $html);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            $cc = $mail->envelope()->cc ?? [];

            return $mail->envelope()->subject === 'Pending Tasks: NH - Pat Principal'
                && $cc === [];
        });
    }

    public function test_digest_marks_due_yesterday_as_past_due(): void
    {
        Mail::fake();

        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'America/New_York'));

        $school = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $role = Role::factory()->create();
        $user = User::factory()->create([
            'email' => 'principal@example.org',
            'display_name' => 'Pat Principal',
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $manager = User::factory()->create(['email' => 'manager@example.org']);
        $school->update(['manager_user_id' => $manager->id]);

        $dueYesterday = $this->openInstance('Due yesterday packet', '2026-12-19', $school, $role);
        $dueYesterday->load(['targetRole', 'school']);

        $digest = app(DigestAssembler::class)->assembleForUser($user);

        $this->assertNotNull($digest);
        $this->assertTrue($digest['has_past_due']);
        $this->assertTrue(ReminderDigestMail::tasksIncludePastDue([$dueYesterday], '2026-12-20'));

        $html = (new ReminderDigestMail($user, [$dueYesterday], [], '2026-12-20', true))->render();
        $this->assertStringContainsString('past-due-warning.png', $html);
        $this->assertStringContainsString('color:#c62828', $html);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) use ($manager) {
            $cc = $mail->envelope()->cc ?? [];

            return $mail->envelope()->subject === 'PAST DUE - Pending Tasks: NH - Pat Principal'
                && count($cc) === 1
                && $cc[0]->address === $manager->email;
        });
    }

    private function openInstance(
        string $title,
        string $dueDate,
        School $school,
        Role $role,
    ): TaskInstance {
        $definition = TaskDefinition::query()->create([
            'title' => $title,
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => $dueDate,
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);
        $definition->schools()->attach($school->id, ['created_at' => now()]);

        return TaskInstance::query()->create([
            'task_definition_id' => $definition->id,
            'school_id' => $school->id,
            'due_date' => $dueDate,
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'school',
            'target_role_id' => $role->id,
            'title_snapshot' => $title,
            'instance_status' => 'open',
            'completed_on' => null,
        ]);
    }
}
