<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\NotificationLog;
use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Notifications\DigestAssembler;
use App\Services\Notifications\ReminderBucket;
use App\Services\Notifications\ReminderDigestService;
use App\Services\Tasks\TaskCompletionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReminderDigestTest extends TestCase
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

    public function test_bucket_mapping_for_due_offsets(): void
    {
        $assembler = app(DigestAssembler::class);
        $today = Carbon::parse('2026-03-10', 'America/New_York')->startOfDay();

        $this->assertSame(
            ReminderBucket::D7,
            $assembler->bucketForDueDate(Carbon::parse('2026-03-17'), $today),
        );
        $this->assertSame(
            ReminderBucket::D3,
            $assembler->bucketForDueDate(Carbon::parse('2026-03-13'), $today),
        );
        $this->assertSame(
            ReminderBucket::D1,
            $assembler->bucketForDueDate(Carbon::parse('2026-03-11'), $today),
        );
        $this->assertSame(
            ReminderBucket::OVERDUE,
            $assembler->bucketForDueDate(Carbon::parse('2026-03-09'), $today),
        );
        $this->assertNull(
            $assembler->bucketForDueDate(Carbon::parse('2026-03-10'), $today),
            'Due today is not a reminder bucket',
        );
        $this->assertNull(
            $assembler->bucketForDueDate(Carbon::parse('2026-03-12'), $today),
            'Due in 2 days is not a reminder bucket',
        );
        $this->assertNull(
            $assembler->bucketForDueDate(Carbon::parse('2026-03-20'), $today),
            'Due in 10 days is not a reminder bucket',
        );
    }

    public function test_assembler_places_tasks_into_correct_digest_buckets(): void
    {
        $d7 = $this->openInstance('Due in seven', '2026-03-17');
        $d3 = $this->openInstance('Due in three', '2026-03-13');
        $d1 = $this->openInstance('Due tomorrow', '2026-03-11');
        $overdue = $this->openInstance('Already late', '2026-03-01');
        $this->openInstance('Not yet', '2026-03-20'); // outside buckets
        $this->openInstance('Due today', '2026-03-10'); // not a bucket

        $digest = app(DigestAssembler::class)->assembleForUser($this->user);

        $this->assertNotNull($digest);
        $this->assertSame('2026-03-10', $digest['digest_date']);
        $this->assertCount(4, $digest['lines']);

        $byId = collect($digest['lines'])->keyBy(fn (array $line) => $line['task']->id);

        $this->assertSame(ReminderBucket::D7, $byId[$d7->id]['bucket']);
        $this->assertSame(ReminderBucket::D3, $byId[$d3->id]['bucket']);
        $this->assertSame(ReminderBucket::D1, $byId[$d1->id]['bucket']);
        $this->assertSame(ReminderBucket::OVERDUE, $byId[$overdue->id]['bucket']);

        // Overdue first, then d1, d3, d7
        $this->assertSame(
            [ReminderBucket::OVERDUE, ReminderBucket::D1, ReminderBucket::D3, ReminderBucket::D7],
            array_column($digest['lines'], 'bucket'),
        );
    }

    public function test_completed_and_disabled_users_are_excluded(): void
    {
        $task = $this->openInstance('Will complete', '2026-03-11');
        app(TaskCompletionService::class)->complete($task, $this->user);

        $this->assertNull(app(DigestAssembler::class)->assembleForUser($this->user->fresh()));

        $this->openInstance('Still open', '2026-03-11');

        $this->user->update(['is_disabled' => true]);
        $this->assertNull(app(DigestAssembler::class)->assembleForUser($this->user->fresh()));
    }

    public function test_individual_mode_only_includes_incomplete_assignee(): void
    {
        $other = User::factory()->create(['email' => 'other@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $other->id,
            'role_id' => $this->role->id,
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);

        $definition = TaskDefinition::query()->create([
            'title' => 'Individual form',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $this->role->id,
            'completion_mode' => 'individual',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-03-11',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);
        $definition->schools()->attach($this->school->id, ['created_at' => now()]);

        $instance = TaskInstance::query()->create([
            'task_definition_id' => $definition->id,
            'school_id' => $this->school->id,
            'due_date' => '2026-03-11',
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'individual',
            'target_role_id' => $this->role->id,
            'title_snapshot' => 'Individual form',
            'instance_status' => 'open',
            'completed_on' => null,
        ]);

        app(TaskCompletionService::class)->complete($instance, $this->user);

        $this->assertNull(app(DigestAssembler::class)->assembleForUser($this->user->fresh()));

        $otherDigest = app(DigestAssembler::class)->assembleForUser($other);
        $this->assertNotNull($otherDigest);
        $this->assertCount(1, $otherDigest['lines']);
        $this->assertSame(ReminderBucket::D1, $otherDigest['lines'][0]['bucket']);
    }

    public function test_send_writes_notification_log_and_dedupes_same_day(): void
    {
        Mail::fake();

        $this->openInstance('Tomorrow', '2026-03-11');
        $this->openInstance('Late', '2026-03-01');

        $service = app(ReminderDigestService::class);
        $first = $service->sendDailyDigests();

        $this->assertSame(1, $first['emails']);
        $this->assertSame(2, $first['lines']);

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) {
            return $mail->hasTo('principal@example.org')
                && count($mail->lines) === 2
                && $mail->digestDate === '2026-03-10';
        });

        $this->assertDatabaseCount('dc_notification_log', 2);
        $buckets = NotificationLog::query()
            ->where('user_id', $this->user->id)
            ->get()
            ->map(fn (NotificationLog $log) => [
                'bucket' => $log->reminder_bucket,
                'date' => $log->digest_date->toDateString(),
            ])
            ->sortBy('bucket')
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing([
            ['bucket' => ReminderBucket::D1, 'date' => '2026-03-10'],
            ['bucket' => ReminderBucket::OVERDUE, 'date' => '2026-03-10'],
        ], $buckets);

        Mail::fake();
        $second = $service->sendDailyDigests();
        $this->assertSame(0, $second['emails']);
        $this->assertSame(0, $second['lines']);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('dc_notification_log', 2);
    }

    public function test_overdue_sends_again_on_next_calendar_day(): void
    {
        Mail::fake();

        $this->openInstance('Still late', '2026-03-01');

        app(ReminderDigestService::class)->sendDailyDigests(
            Carbon::parse('2026-03-10', 'America/New_York')->startOfDay(),
        );
        $this->assertDatabaseCount('dc_notification_log', 1);

        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-03-11 09:00:00', 'America/New_York'));

        $result = app(ReminderDigestService::class)->sendDailyDigests();
        $this->assertSame(1, $result['emails']);
        $this->assertSame(1, $result['lines']);
        $this->assertDatabaseCount('dc_notification_log', 2);
        $this->assertEquals(2, NotificationLog::query()->where('reminder_bucket', ReminderBucket::OVERDUE)->count());
    }

    public function test_artisan_command_dry_run_does_not_send_or_log(): void
    {
        Mail::fake();
        $this->openInstance('Tomorrow', '2026-03-11');

        $this->artisan('dc:send-reminder-digests', ['--dry-run' => true])
            ->expectsOutputToContain('Would send 1 digest email(s) covering 1 task line(s)')
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('dc_notification_log', 0);
    }

    public function test_single_email_per_person_not_per_task(): void
    {
        Mail::fake();

        $this->openInstance('A', '2026-03-11');
        $this->openInstance('B', '2026-03-13');
        $this->openInstance('C', '2026-03-17');

        $this->artisan('dc:send-reminder-digests')->assertSuccessful();

        Mail::assertSent(ReminderDigestMail::class, 1);
        Mail::assertSent(ReminderDigestMail::class, fn (ReminderDigestMail $mail) => count($mail->lines) === 3);
    }

    private function openInstance(string $title, string $dueDate): TaskInstance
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
        $definition->schools()->attach($this->school->id, ['created_at' => now()]);

        return TaskInstance::query()->create([
            'task_definition_id' => $definition->id,
            'school_id' => $this->school->id,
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
}
