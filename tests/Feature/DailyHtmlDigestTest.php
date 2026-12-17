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
use App\Services\Notifications\DigestAssembler;
use App\Services\Notifications\DigestEligibility;
use App\Services\Notifications\ReminderDigestService;
use App\Services\Tasks\TaskCompletionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyHtmlDigestTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $otherSchool;

    private Role $role;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-03-10 09:00:00', 'America/New_York'));

        $this->school = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $this->otherSchool = School::factory()->create(['name' => 'South High', 'code' => 'SH']);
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
        UserRoleAssignment::query()->create([
            'user_id' => $this->user->id,
            'role_id' => $this->role->id,
            'school_id' => $this->otherSchool->id,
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

    public function test_assembler_groups_by_school_and_splits_org_bucket(): void
    {
        $this->openInstance('North task', '2026-03-11', $this->school);
        $this->openInstance('South task', '2026-03-12', $this->otherSchool);

        $districtRole = Role::factory()->create([
            'name' => 'District Office',
            'scope' => 'district',
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $this->user->id,
            'role_id' => $districtRole->id,
            'school_id' => null,
            'is_active' => true,
        ]);
        $this->openDistrictInstance('District-wide', '2026-03-13', $districtRole);

        $digests = app(DigestAssembler::class)->assembleDigestsForUser($this->user);

        $this->assertCount(3, $digests);
        $names = array_column($digests, 'school_name');
        $this->assertEqualsCanonicalizing(['North High', 'South High', config('branding.organization_name')], $names);
    }

    public function test_email_subject_without_past_due_tasks(): void
    {
        $task = $this->openInstance('Upcoming', '2026-03-15', $this->school);
        $task->load('targetRole');

        $mail = new ReminderDigestMail($this->user, 'North High', [$task], '2026-03-10', false);

        $this->assertSame('Pending Tasks: North High', $mail->envelope()->subject);
    }

    public function test_email_subject_with_past_due_tasks(): void
    {
        $task = $this->openInstance('Late', '2026-03-01', $this->school);
        $task->load('targetRole');

        $mail = new ReminderDigestMail($this->user, 'North High', [$task], '2026-03-10', true);

        $this->assertSame('PAST DUE - Pending Tasks: North High', $mail->envelope()->subject);
    }

    public function test_tasks_include_past_due_helper_matches_digest_date(): void
    {
        $past = $this->openInstance('Late', '2026-03-09', $this->school);
        $upcoming = $this->openInstance('Soon', '2026-03-15', $this->school);

        $digestDate = '2026-03-10';

        $this->assertTrue(ReminderDigestMail::tasksIncludePastDue([$past, $upcoming], $digestDate));
        $this->assertFalse(ReminderDigestMail::tasksIncludePastDue([$upcoming], $digestDate));
    }

    public function test_preview_scenarios_expose_expected_subjects(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'upcoming']))
            ->assertOk()
            ->assertSee('Subject:', false)
            ->assertSee('Pending Tasks: North High', false)
            ->assertDontSee('PAST DUE -', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.digest-preview', ['scenario' => 'past-due']))
            ->assertOk()
            ->assertSee('PAST DUE - Pending Tasks: North High', false)
            ->assertSee('2026-12-16', false);
    }

    public function test_digest_html_includes_https_task_links(): void
    {
        config(['app.url' => 'http://example.test']);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://example.test');

        $task = $this->openInstance('Linked task', '2026-03-11', $this->school);
        $task->load('targetRole');

        $html = (new ReminderDigestMail(
            $this->user,
            'North High',
            [$task],
            '2026-03-10',
            false,
        ))->render();

        $expected = 'https://example.test/school/tasks/'.$task->id;
        $this->assertStringContainsString('href="'.$expected.'"', $html);
        $this->assertStringContainsString('Linked task', $html);
        $this->assertStringContainsString('Completer Digest', $html);
    }

    public function test_settings_save_persists_digest_fields(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'organization_name' => 'Lake County Schools',
                'digest_intro_html' => '<p>Custom intro</p><script>alert(1)</script>',
                'digest_send_time' => '08:30',
                'digest_timezone' => 'America/Chicago',
            ])
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('Lake County Schools', Setting::getValue('organization_name'));
        $this->assertSame('<p>Custom intro</p>', Setting::getValue('digest_intro_html'));
        $this->assertSame('08:30', Setting::getValue('digest_send_time'));
        $this->assertSame('America/Chicago', Setting::getValue('digest_timezone'));
    }

    public function test_district_view_gets_settings_but_put_returns_403(): void
    {
        $viewer = User::factory()->districtView()->create();

        $this->actingAs($viewer)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Settings')
            ->assertDontSee('Save settings');

        $this->actingAs($viewer)
            ->put(route('admin.settings.update'), [
                'organization_name' => 'Hacked',
                'digest_send_time' => '09:00',
                'digest_timezone' => 'UTC',
            ])
            ->assertForbidden();
    }

    public function test_send_writes_digest_send_log_and_dedupes_per_school_same_day(): void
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
                && count($mail->tasks) === 2
                && $mail->schoolName === 'North High';
        });

        $this->assertDatabaseCount('dc_digest_send_log', 1);

        Mail::fake();
        $second = $service->sendDailyDigests();
        $this->assertSame(0, $second['emails']);
        Mail::assertNothingSent();
    }

    public function test_two_schools_send_two_emails(): void
    {
        Mail::fake();

        $this->openInstance('At north', '2026-03-11', $this->school);
        $this->openInstance('At south', '2026-03-11', $this->otherSchool);

        $service = app(ReminderDigestService::class);
        $result = $service->sendDailyDigests();

        $this->assertSame(2, $result['emails']);
        Mail::assertSent(ReminderDigestMail::class, 2);
    }

    private function openInstance(string $title, string $dueDate, School $school): TaskInstance
    {
        $definition = TaskDefinition::query()->create([
            'title' => $title,
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $this->role->id,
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
            'target_role_id' => $this->role->id,
            'title_snapshot' => $title,
            'instance_status' => 'open',
            'completed_on' => null,
        ]);
    }

    private function openDistrictInstance(string $title, string $dueDate, Role $districtRole): TaskInstance
    {
        $definition = TaskDefinition::query()->create([
            'title' => $title,
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $districtRole->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'all_schools',
            'anchor_due_date' => $dueDate,
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);

        return TaskInstance::query()->create([
            'task_definition_id' => $definition->id,
            'school_id' => null,
            'due_date' => $dueDate,
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'school',
            'target_role_id' => $districtRole->id,
            'title_snapshot' => $title,
            'instance_status' => 'open',
            'completed_on' => null,
        ]);
    }
}