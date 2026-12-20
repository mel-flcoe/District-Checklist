<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\EmailLog;
use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Notifications\ReminderDigestService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DailyUserDigestNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-03-10 09:00:00', 'America/New_York'));
    }

    public function test_guest_is_redirected_from_the_confirm_page(): void
    {
        $recipient = User::factory()->create();

        $this->get(route('admin.users.notification.confirm', $recipient))
            ->assertRedirect();
    }

    /**
     * @return array<string, array{0: callable(): User}>
     */
    public static function usersWhoCannotSend(): array
    {
        return [
            'district manager' => [fn (): User => User::factory()->districtManager()->create()],
            'district view' => [fn (): User => User::factory()->districtView()->create()],
            'regular user' => [fn (): User => User::factory()->create()],
            'disabled district admin' => [fn (): User => User::factory()->districtAdmin()->disabled()->create()],
        ];
    }

    #[DataProvider('usersWhoCannotSend')]
    public function test_non_admin_cannot_open_or_send_the_daily_notification(callable $makeUser): void
    {
        $actor = $makeUser();
        $recipient = User::factory()->create();

        $this->actingAs($actor)
            ->get(route('admin.users.notification.confirm', $recipient))
            ->assertForbidden();

        $this->actingAs($actor)
            ->post(route('admin.users.notification.send', $recipient), ['confirmed' => '1'])
            ->assertForbidden();
    }

    public function test_district_manager_does_not_see_the_send_action(): void
    {
        $manager = User::factory()->districtManager()->create();
        $recipient = User::factory()->create();

        $this->actingAs($manager)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Send notification');

        $this->actingAs($manager)
            ->get(route('admin.users.show', $recipient))
            ->assertOk()
            ->assertDontSee('Send notification');
    }

    public function test_district_admin_sees_send_notification_on_the_user_page_only(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $recipient = User::factory()->create([
            'email' => 'pat.lee@example.com',
        ]);
        $disabled = User::factory()->disabled()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Send notification');

        $this->actingAs($admin)
            ->get(route('admin.users.show', $recipient))
            ->assertOk()
            ->assertSee('Send notification')
            ->assertSee(route('admin.users.notification.confirm', $recipient), false)
            ->assertDontSee('name="subject"', false)
            ->assertDontSee('name="message"', false);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $disabled))
            ->assertOk()
            ->assertDontSee('Send notification');
    }

    public function test_confirm_page_asks_to_send_the_daily_notification_without_compose_fields(): void
    {
        [$recipient] = $this->completerWithOpenTask();
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.notification.confirm', $recipient))
            ->assertOk()
            ->assertSee('Send '.$recipient->first_name.' '.$recipient->last_name.' the daily notification for today.', false)
            ->assertSee($recipient->email, false)
            ->assertSee('onsubmit="return confirm(', false)
            ->assertSee('Send this user the daily notification?', false)
            ->assertDontSee('name="subject"', false)
            ->assertDontSee('name="message"', false)
            ->assertSee('name="viewport"', false);
    }

    public function test_confirm_send_delivers_the_daily_digest_and_logs_it_without_the_day_guard(): void
    {
        Mail::fake();

        [$recipient] = $this->completerWithOpenTask('pat.digest@example.com');
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->from(route('admin.users.notification.confirm', $recipient))
            ->post(route('admin.users.notification.send', $recipient), ['confirmed' => '1'])
            ->assertRedirect(route('admin.users.show', $recipient));

        $this->actingAs($admin)
            ->get(route('admin.users.show', $recipient))
            ->assertOk()
            ->assertSee('Daily notification sent to pat.digest@example.com.');

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) use ($recipient) {
            return $mail->hasTo($recipient->email);
        });
        Mail::assertSentCount(1);
        $this->assertDatabaseCount('dc_digest_send_log', 0);

        $log = EmailLog::query()->where('user_id', $recipient->id)->firstOrFail();
        $this->assertSame($recipient->email, $log->recipient_email);
        $this->assertSame('2026-03-10', $log->digest_date->toDateString());
        $this->assertSame(EmailLog::OUTCOME_SENT, $log->outcome);
        $this->assertNull($log->reason);
    }

    public function test_send_without_confirmation_is_rejected(): void
    {
        Mail::fake();

        [$recipient] = $this->completerWithOpenTask();
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->from(route('admin.users.notification.confirm', $recipient))
            ->post(route('admin.users.notification.send', $recipient))
            ->assertRedirect(route('admin.users.notification.confirm', $recipient))
            ->assertSessionHasErrors(['confirmed' => 'Confirm the send before the daily notification goes out.']);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('dc_email_log', 0);
        $this->assertDatabaseCount('dc_digest_send_log', 0);
    }

    public function test_empty_digest_is_reported_and_not_sent(): void
    {
        Mail::fake();

        $recipient = User::factory()->create([
            'email' => 'empty.digest@example.com',
        ]);
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.notification.confirm', $recipient))
            ->assertOk()
            ->assertSee('This user has no qualifying daily notification lines, so no email will be sent.', false)
            ->assertDontSee('Confirm send');

        $this->actingAs($admin)
            ->from(route('admin.users.notification.confirm', $recipient))
            ->post(route('admin.users.notification.send', $recipient), ['confirmed' => '1'])
            ->assertRedirect(route('admin.users.show', $recipient))
            ->assertSessionHasErrors(['notification' => 'This user has no qualifying daily notification lines, so no email was sent.']);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('dc_email_log', 0);
        $this->assertDatabaseCount('dc_digest_send_log', 0);
    }

    public function test_scheduled_digest_can_still_send_the_same_day_after_a_manual_send(): void
    {
        Mail::fake();

        [$recipient] = $this->completerWithOpenTask('same.day@example.com');
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.notification.send', $recipient), ['confirmed' => '1'])
            ->assertRedirect(route('admin.users.show', $recipient));

        $this->assertDatabaseCount('dc_digest_send_log', 0);

        Mail::fake();
        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertSent(ReminderDigestMail::class, function (ReminderDigestMail $mail) use ($recipient) {
            return $mail->hasTo($recipient->email);
        });
        $this->assertDatabaseHas('dc_digest_send_log', [
            'user_id' => $recipient->id,
        ]);
        $this->assertSame(2, EmailLog::query()->where('user_id', $recipient->id)->where('outcome', EmailLog::OUTCOME_SENT)->count());
    }

    public function test_old_compose_routes_are_gone(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->get('/admin/notifications/create')
            ->assertNotFound();
    }

    /**
     * @return array{0: User, 1: School, 2: Role}
     */
    private function completerWithOpenTask(string $email = 'principal@example.org'): array
    {
        $school = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Completer']);
        $user = User::factory()->create(['email' => $email]);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $definition = TaskDefinition::query()->create([
            'title' => 'Tomorrow packet',
            'description' => null,
            'origin' => 'district',
            'created_at_school_id' => null,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-03-11',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 3,
            'is_active' => true,
        ]);
        $definition->schools()->attach($school->id, ['created_at' => now()]);

        TaskInstance::query()->create([
            'task_definition_id' => $definition->id,
            'school_id' => $school->id,
            'due_date' => '2026-03-11',
            'period_key' => 'ONCE',
            'origin' => 'district',
            'completion_mode' => 'school',
            'target_role_id' => $role->id,
            'title_snapshot' => 'Tomorrow packet',
            'instance_status' => 'open',
            'completed_on' => null,
        ]);

        return [$user, $school, $role];
    }
}
