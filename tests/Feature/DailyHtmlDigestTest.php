<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\Role;
use App\Models\School;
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
use Illuminate\Support\Facades\URL;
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

    public function test_email_subject_uses_school_code_and_recipient_display_name(): void
    {
        $task = $this->openInstance('Upcoming', '2026-03-15', $this->school);
        $task->load(['targetRole', 'school']);

        $mail = new ReminderDigestMail($this->user, [$task], [], '2026-03-10', false);

        $this->assertSame('Pending Tasks: NH - Pat Principal', $mail->envelope()->subject);
    }

    public function test_email_subject_lists_multiple_school_codes(): void
    {
        $otherSchool = School::factory()->create(['name' => 'South High', 'code' => 'SH']);
        $taskA = $this->openInstance('A', '2026-03-15', $this->school);
        $taskB = $this->openInstance('B', '2026-03-15', $otherSchool);
        $taskA->load(['school', 'targetRole']);
        $taskB->load(['school', 'targetRole']);

        $mail = new ReminderDigestMail($this->user, [$taskA, $taskB], [], '2026-03-10', false);

        $this->assertSame('Pending Tasks: NH, SH - Pat Principal', $mail->envelope()->subject);
    }

    public function test_email_subject_uses_school_name_when_code_missing(): void
    {
        $this->school->update(['code' => null]);
        $recipient = User::factory()->create([
            'first_name' => 'Pat',
            'last_name' => 'Principal',
            'display_name' => '',
        ]);
        $task = $this->openInstance('Upcoming', '2026-03-15', $this->school->fresh());
        $task->load(['targetRole', 'school']);

        $mail = new ReminderDigestMail($recipient, [$task], [], '2026-03-10', false);

        $this->assertSame('Pending Tasks: North High - Pat Principal', $mail->envelope()->subject);
    }

    public function test_email_subject_with_past_due_prefix(): void
    {
        $task = $this->openInstance('Late', '2026-03-01', $this->school);
        $task->load(['targetRole', 'school']);

        $mail = new ReminderDigestMail($this->user, [$task], [], '2026-03-10', true);

        $this->assertSame('PAST DUE - Pending Tasks: NH - Pat Principal', $mail->envelope()->subject);
    }

    public function test_past_due_email_ccs_school_manager(): void
    {
        Mail::fake();

        $manager = User::factory()->create(['email' => 'manager@example.org']);
        $this->school->update(['manager_user_id' => $manager->id]);

        $this->openInstance('Late', '2026-03-01', $this->school);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) use ($manager) {
            $cc = $mail->envelope()->cc ?? [];

            return count($cc) === 1 && $cc[0]->address === $manager->email;
        });
    }

    public function test_past_due_does_not_cc_recipient_when_they_are_manager(): void
    {
        Mail::fake();

        $this->school->update(['manager_user_id' => $this->user->id]);
        $this->openInstance('Late', '2026-03-01', $this->school);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            $cc = $mail->envelope()->cc ?? [];

            return $cc === [];
        });
    }

    public function test_no_manager_cc_when_nothing_is_past_due(): void
    {
        Mail::fake();

        $manager = User::factory()->create(['email' => 'manager@example.org']);
        $this->school->update(['manager_user_id' => $manager->id]);

        $this->openInstance('Soon', '2026-03-15', $this->school);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            $cc = $mail->envelope()->cc ?? [];

            return $cc === [];
        });
    }

    public function test_past_due_ccs_managers_for_each_school_with_overdue_tasks(): void
    {
        Mail::fake();

        $southMgr = User::factory()->create(['email' => 'south-mgr@example.org']);
        $south = School::factory()->create(['code' => 'SH', 'manager_user_id' => $southMgr->id]);
        $northMgr = User::factory()->create(['email' => 'north-mgr@example.org']);
        $this->school->update(['manager_user_id' => $northMgr->id]);

        UserRoleAssignment::query()->create([
            'user_id' => $this->user->id,
            'role_id' => $this->role->id,
            'school_id' => $south->id,
            'is_active' => true,
        ]);

        $this->openInstance('Late north', '2026-03-01', $this->school);
        $this->openInstance('Late south', '2026-03-02', $south);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            $emails = array_map(fn ($address) => $address->address, $mail->envelope()->cc ?? []);

            return count($emails) === 2
                && in_array('north-mgr@example.org', $emails, true)
                && in_array('south-mgr@example.org', $emails, true);
        });
    }

    public function test_digest_html_includes_https_task_links_warning_icon_and_formatted_dates(): void
    {
        config(['app.url' => 'http://example.test']);
        URL::forceRootUrl('http://example.test');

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

    public function test_digest_html_includes_twenty_word_description_teaser(): void
    {
        $words = [];
        for ($i = 1; $i <= 25; $i++) {
            $words[] = 'word'.$i;
        }

        $task = $this->openInstance('Teaser task', '2026-03-12', $this->school);
        $task->definition->update([
            'description' => '<p>'.implode(' ', $words).'</p>',
        ]);
        $task->load(['definition', 'targetRole']);

        $html = (new ReminderDigestMail(
            $this->user,
            [$task],
            [],
            '2026-03-10',
            false,
        ))->render();

        $expectedTeaser = implode(' ', array_slice($words, 0, 20)).'...';
        $this->assertStringContainsString($expectedTeaser, $html);
        $this->assertStringNotContainsString('word21', $html);
        $this->assertStringNotContainsString('<p>'.implode(' ', $words).'</p>', $html);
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
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'application_name' => 'District Checklist',
                'school_district_term' => 'School district',
                'organization_name' => 'Lake County Schools',
                'digest_intro_html' => '<p>Custom intro</p>',
                'digest_send_time' => '08:30',
                'materialize_time' => '05:15',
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
                'application_name' => 'Hacked',
                'school_district_term' => 'School district',
                'organization_name' => 'Hacked',
                'digest_send_time' => '09:00',
                'materialize_time' => '05:15',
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

    public function test_preview_scenarios_show_school_code_subjects_and_formatted_heading(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'upcoming']))
            ->assertOk()
            ->assertSee('Pending Tasks: NH - Alex Sample', false)
            ->assertDontSee('PAST DUE -', false)
            ->assertSee('Dec 18, 2026', false)
            ->assertSee('Dec 17, 2026', false)
            ->assertDontSee('2026-12-17', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'past-due']))
            ->assertOk()
            ->assertSee('PAST DUE - Pending Tasks: NH - Alex Sample', false)
            ->assertSee('Dec 16, 2026', false)
            ->assertSee('past-due-warning.png', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'school-status']))
            ->assertOk()
            ->assertSee('Pending Tasks: NH - Alex Sample', false)
            ->assertSee('Open tasks at your school (other roles)', false)
            ->assertSee('Dec 17, 2026', false)
            ->assertSee('Dec 19, 2026', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'combined']))
            ->assertOk()
            ->assertSee('PAST DUE - Pending Tasks: NH - Alex Sample', false)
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

    public function test_my_tasks_shows_twenty_word_description_teaser(): void
    {
        $words = [];
        for ($i = 1; $i <= 25; $i++) {
            $words[] = 'alpha'.$i;
        }

        $task = $this->openInstance('List teaser', '2026-03-12', $this->school);
        $task->definition->update([
            'description' => '<p><strong>'.implode(' ', $words).'</strong></p>',
        ]);

        $expectedTeaser = implode(' ', array_slice($words, 0, 20)).'...';

        $this->actingAs($this->user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee($expectedTeaser, false)
            ->assertDontSee('alpha21', false);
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
