<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\DigestSendLog;
use App\Models\Role;
use App\Models\School;
use App\Models\Setting;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\DigestSettings;
use App\Services\Notifications\DigestAssembler;
use App\Services\Notifications\DigestEligibility;
use App\Services\Notifications\ReminderDigestService;
use App\Support\DateDisplay;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyHtmlDigestTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Role $role;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-03-10 09:00:00', 'America/New_York'));

        $this->school = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $this->role = Role::factory()->create(['name' => 'Completer Digest']);
        $this->user = User::factory()->create([
            'email' => 'principal@example.org',
            'display_name' => 'Pat Principal',
        ]);

        UserRoleAssignment::query()->create([
            'user_id' => $this->user->id,
            'role_id' => $this->role->id,
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);
    }

    public function test_eligibility_window_includes_past_due_today_and_next_seven_days(): void
    {
        $eligibility = app(DigestEligibility::class);
        $today = Carbon::parse('2026-03-10', 'America/New_York')->startOfDay();

        $this->assertTrue($eligibility->isEligible(Carbon::parse('2026-03-01'), $today));
        $this->assertTrue($eligibility->isEligible(Carbon::parse('2026-03-10'), $today));
        $this->assertTrue($eligibility->isEligible(Carbon::parse('2026-03-17'), $today));
        $this->assertFalse($eligibility->isEligible(Carbon::parse('2026-03-18'), $today));
    }

    public function test_assembler_returns_one_digest_per_user_combining_schools(): void
    {
        $otherSchool = School::factory()->create(['name' => 'South High', 'code' => 'SH']);
        UserRoleAssignment::query()->create([
            'user_id' => $this->user->id,
            'role_id' => $this->role->id,
            'school_id' => $otherSchool->id,
            'is_active' => true,
        ]);

        $this->openInstance('North task', '2026-03-11', $this->school);
        $this->openInstance('South task', '2026-03-12', $otherSchool);

        $digest = app(DigestAssembler::class)->assembleForUser($this->user);

        $this->assertNotNull($digest);
        $this->assertCount(2, $digest['own_tasks']);
        $this->assertSame([], $digest['school_status_tasks']);
    }

    public function test_email_subject_uses_organization_name(): void
    {
        Setting::setValue('organization_name', 'Lake County Schools');
        $task = $this->openInstance('Upcoming', '2026-03-15', $this->school);
        $task->load('targetRole');

        $mail = new ReminderDigestMail($this->user, [$task], [], '2026-03-10', false);

        $this->assertSame('Pending Tasks: Lake County Schools', $mail->envelope()->subject);
    }

    public function test_email_subject_with_past_due_tasks_uses_organization_name(): void
    {
        Setting::setValue('organization_name', 'Lake County Schools');
        $task = $this->openInstance('Late', '2026-03-01', $this->school);
        $task->load('targetRole');

        $mail = new ReminderDigestMail($this->user, [$task], [], '2026-03-10', true);

        $this->assertSame('PAST DUE - Pending Tasks: Lake County Schools', $mail->envelope()->subject);
    }

    public function test_digest_html_includes_https_task_links_warning_icon_and_formatted_dates(): void
    {
        config(['app.url' => 'http://example.test']);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://example.test');

        $past = $this->openInstance('Late task', '2026-03-09', $this->school);
        $past->load('targetRole');

        $html = (new ReminderDigestMail(
            $this->user,
            [$past],
            [],
            '2026-03-10',
            true,
        ))->render();

        $expected = 'https://example.test/school/tasks/'.$past->id;
        $this->assertStringContainsString('href="'.$expected.'"', $html);
        $this->assertStringContainsString('/images/past-due-warning.png', $html);
        $this->assertStringContainsString(DateDisplay::format('2026-03-09'), $html);
        $this->assertStringContainsString('color:#c62828', $html);
    }

    public function test_school_status_section_included_when_viewer_and_other_role_has_tasks(): void
    {
        $viewerRole = Role::factory()->schoolViewer()->create(['name' => 'Status Watcher']);
        $otherRole = Role::factory()->create(['name' => 'Counselor', 'can_complete_own' => true]);

        $viewer = User::factory()->create(['email' => 'viewer@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $viewer->id,
            'role_id' => $viewerRole->id,
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);

        $this->openInstance('Counselor work', '2026-03-12', $this->school, $otherRole);

        $digest = app(DigestAssembler::class)->assembleForUser($viewer);

        $this->assertNotNull($digest);
        $this->assertSame([], $digest['own_tasks']);
        $this->assertCount(1, $digest['school_status_tasks']);
    }

    public function test_no_digest_when_no_own_or_school_status_tasks(): void
    {
        $viewerRole = Role::factory()->schoolViewer()->create();
        $viewer = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $viewer->id,
            'role_id' => $viewerRole->id,
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);

        $this->assertNull(app(DigestAssembler::class)->assembleForUser($viewer));
    }

    public function test_settings_save_persists_organization_name(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'organization_name' => 'Lake County Schools',
                'digest_intro_html' => '<p>Custom intro</p>',
                'digest_send_time' => '08:30',
                'digest_timezone' => 'America/Chicago',
            ])
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('Lake County Schools', app(DigestSettings::class)->organizationName());
    }

    public function test_district_view_gets_settings_but_put_returns_403(): void
    {
        $viewer = User::factory()->districtView()->create();

        $this->actingAs($viewer)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Organization name', false)
            ->assertDontSee('Save settings');

        $this->actingAs($viewer)
            ->put(route('admin.settings.update'), [
                'organization_name' => 'Hacked',
                'digest_send_time' => '09:00',
                'digest_timezone' => 'UTC',
            ])
            ->assertForbidden();
    }

    public function test_send_writes_one_digest_send_log_per_user_per_day(): void
    {
        Mail::fake();

        $this->openInstance('Tomorrow', '2026-03-11', $this->school);
        $this->openInstance('Late', '2026-03-01', $this->school);

        $service = app(ReminderDigestService::class);
        $first = $service->sendDailyDigests();

        $this->assertSame(1, $first['emails']);
        $this->assertSame(2, $first['lines']);

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            return $mail->hasTo('principal@example.org')
                && count($mail->ownTasks) === 2;
        });

        $this->assertDatabaseCount('dc_digest_send_log', 1);

        Mail::fake();
        $second = $service->sendDailyDigests();
        $this->assertSame(0, $second['emails']);
        Mail::assertNothingSent();
    }

    public function test_preview_scenarios_show_organization_subjects_and_school_status_section(): void
    {
        Setting::setValue('organization_name', 'Riverside School District');
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'upcoming']))
            ->assertOk()
            ->assertSee('Pending Tasks: Riverside School District', false)
            ->assertDontSee('PAST DUE -', false)
            ->assertSee('Dec 18, 2026', false)
            ->assertSee('Dec 17, 2026', false)
            ->assertDontSee('2026-12-17', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'past-due']))
            ->assertOk()
            ->assertSee('PAST DUE - Pending Tasks: Riverside School District', false)
            ->assertSee('Dec 16, 2026', false)
            ->assertSee('past-due-warning.png', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'school-status']))
            ->assertOk()
            ->assertSee('Open tasks at your school (other roles)', false)
            ->assertSee('Counselor caseload review', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'combined']))
            ->assertOk()
            ->assertSee('PAST DUE - Pending Tasks: Riverside School District', false)
            ->assertSee('Your assigned tasks', false)
            ->assertSee('Open tasks at your school (other roles)', false)
            ->assertDontSee('2026-12-17', false);
    }

    public function test_my_tasks_displays_formatted_due_dates(): void
    {
        $this->openInstance('Format me', '2026-03-05', $this->school);

        $this->actingAs($this->user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Mar 05, 2026', false);
    }

    private function openInstance(
        string $title,
        string $dueDate,
        School $school,
        ?Role $role = null,
    ): TaskInstance {
        $role ??= $this->role;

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