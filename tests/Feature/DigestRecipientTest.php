<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Notifications\DigestAssembler;
use App\Services\Notifications\ReminderDigestService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DigestRecipientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-03-10 09:00:00', 'America/New_York'));
    }

    /**
     * @return array<string, array{0: callable(): User}>
     */
    public static function districtUsersWithoutSchoolManagerAssignment(): array
    {
        return [
            'district view' => [fn (): User => User::factory()->districtView()->create()],
            'district admin' => [fn (): User => User::factory()->districtAdmin()->create()],
            'district manager' => [fn (): User => User::factory()->districtManager()->create()],
        ];
    }

    #[DataProvider('districtUsersWithoutSchoolManagerAssignment')]
    public function test_district_user_who_manages_no_school_gets_no_digest(callable $makeUser): void
    {
        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Counselor']);
        $user = $makeUser();
        $this->openInstance('Counselor work', '2026-03-12', $school, $role);

        $digest = app(DigestAssembler::class)->assembleForUser($user);

        $this->assertNull($digest);
    }

    public function test_district_view_still_opens_school_status_for_every_school(): void
    {
        $school = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Counselor']);
        $viewer = User::factory()->districtView()->create();
        $this->openInstance('Counselor work', '2026-03-12', $school, $role);

        $this->actingAs($viewer)
            ->get(route('school.status'))
            ->assertOk()
            ->assertSee('Counselor work', false);
    }

    public function test_school_staff_completer_who_is_not_a_manager_still_gets_own_tasks(): void
    {
        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Principal']);
        $staff = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $staff->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $this->openInstance('Principal packet', '2026-03-12', $school, $role);

        $digest = app(DigestAssembler::class)->assembleForUser($staff);

        $this->assertNotNull($digest);
        $this->assertCount(1, $digest['own_tasks']);
        $this->assertSame([], $digest['school_status_tasks']);
    }

    public function test_school_status_role_gets_other_role_tasks_for_the_assigned_school_only(): void
    {
        $north = School::factory()->create(['code' => 'NH']);
        $south = School::factory()->create(['code' => 'SH']);
        $viewerRole = Role::factory()->schoolViewer()->create(['name' => 'Status Watcher']);
        $otherRole = Role::factory()->create(['name' => 'Counselor']);
        $viewer = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $viewer->id,
            'role_id' => $viewerRole->id,
            'school_id' => $north->id,
            'is_active' => true,
        ]);
        $northTask = $this->openInstance('North counselor', '2026-03-12', $north, $otherRole);
        $this->openInstance('South counselor', '2026-03-12', $south, $otherRole);

        $digest = app(DigestAssembler::class)->assembleForUser($viewer);

        $this->assertNotNull($digest);
        $this->assertSame([], $digest['own_tasks']);
        $this->assertCount(1, $digest['school_status_tasks']);
        $this->assertSame($northTask->id, $digest['school_status_tasks'][0]->id);
    }

    public function test_district_view_with_school_status_role_gets_that_school_only(): void
    {
        $north = School::factory()->create(['code' => 'NH']);
        $south = School::factory()->create(['code' => 'SH']);
        $viewerRole = Role::factory()->schoolViewer()->create(['name' => 'Status Watcher']);
        $otherRole = Role::factory()->create(['name' => 'Counselor']);
        $viewer = User::factory()->districtView()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $viewer->id,
            'role_id' => $viewerRole->id,
            'school_id' => $north->id,
            'is_active' => true,
        ]);
        $northTask = $this->openInstance('North counselor', '2026-03-12', $north, $otherRole);
        $this->openInstance('South counselor', '2026-03-12', $south, $otherRole);

        $digest = app(DigestAssembler::class)->assembleForUser($viewer);

        $this->assertNotNull($digest);
        $this->assertSame([], $digest['own_tasks']);
        $this->assertCount(1, $digest['school_status_tasks']);
        $this->assertSame($northTask->id, $digest['school_status_tasks'][0]->id);
    }

    public function test_managing_a_school_does_not_add_to_school_status_lines(): void
    {
        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Counselor']);
        $manager = User::factory()->districtView()->create();
        $school->update(['manager_user_id' => $manager->id]);
        $this->openInstance('Counselor work', '2026-03-12', $school, $role);

        $digest = app(DigestAssembler::class)->assembleForUser($manager);

        $this->assertNull($digest);
    }

    public function test_district_manager_who_manages_a_school_gets_own_task_digest(): void
    {
        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Principal']);
        $manager = User::factory()->districtManager()->create();
        $school->update(['manager_user_id' => $manager->id]);
        UserRoleAssignment::query()->create([
            'user_id' => $manager->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $this->openInstance('Principal packet', '2026-03-12', $school, $role);

        $digest = app(DigestAssembler::class)->assembleForUser($manager);

        $this->assertNotNull($digest);
        $this->assertCount(1, $digest['own_tasks']);
        $this->assertSame([], $digest['school_status_tasks']);
    }

    public function test_district_manager_who_manages_no_school_gets_no_own_task_digest(): void
    {
        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Principal']);
        $manager = User::factory()->districtManager()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $manager->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $this->openInstance('Principal packet', '2026-03-12', $school, $role);

        $digest = app(DigestAssembler::class)->assembleForUser($manager);

        $this->assertNull($digest);
    }

    public function test_scheduled_digest_does_not_mail_district_view_without_a_status_role(): void
    {
        Mail::fake();

        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Principal']);
        $staff = User::factory()->create(['email' => 'staff@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $staff->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $viewer = User::factory()->districtView()->create(['email' => 'viewer@example.org']);
        $this->openInstance('Principal packet', '2026-03-12', $school, $role);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            return $mail->hasTo('staff@example.org');
        });
        Mail::assertNotSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            return $mail->hasTo('viewer@example.org');
        });
        Mail::assertSentCount(1);
    }

    public function test_manual_send_follows_the_same_district_view_rule(): void
    {
        Mail::fake();

        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Counselor']);
        $viewer = User::factory()->districtView()->create([
            'email' => 'viewer.manual@example.org',
        ]);
        $admin = User::factory()->districtAdmin()->create();
        $this->openInstance('Counselor work', '2026-03-12', $school, $role);

        $this->actingAs($admin)
            ->get(route('admin.users.notification.confirm', $viewer))
            ->assertOk()
            ->assertSee('This user has no qualifying daily notification lines, so no email will be sent.', false)
            ->assertDontSee('Confirm send');

        $this->actingAs($admin)
            ->from(route('admin.users.notification.confirm', $viewer))
            ->post(route('admin.users.notification.send', $viewer), ['confirmed' => '1'])
            ->assertRedirect(route('admin.users.show', $viewer))
            ->assertSessionHasErrors(['notification' => 'This user has no qualifying daily notification lines, so no email was sent.']);

        Mail::assertNothingSent();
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
