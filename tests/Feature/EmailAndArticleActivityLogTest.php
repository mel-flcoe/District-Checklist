<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleRead;
use App\Models\ArticleReadEvent;
use App\Models\EmailLog;
use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Articles\ArticleService;
use App\Services\Notifications\DigestSkipReason;
use App\Services\Notifications\ReminderDigestService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class EmailAndArticleActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-03-10 09:00:00', 'America/New_York'));
    }

    public function test_digest_send_writes_sent_email_log_and_keeps_once_per_day_guard(): void
    {
        Mail::fake();

        [$user, $school, $role] = $this->completer();
        $this->openInstance('Tomorrow', '2026-03-11', $school, $role);

        $result = app(ReminderDigestService::class)->sendDailyDigests();

        $this->assertSame(1, $result['emails']);
        $this->assertDatabaseCount('dc_digest_send_log', 1);
        $log = EmailLog::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($user->email, $log->recipient_email);
        $this->assertSame('2026-03-10', $log->digest_date->toDateString());
        $this->assertSame(EmailLog::OUTCOME_SENT, $log->outcome);
        $this->assertNotNull($log->subject);
        $this->assertSame(1, $log->task_line_count);

        Mail::fake();
        $second = app(ReminderDigestService::class)->sendDailyDigests();
        $this->assertSame(0, $second['emails']);
        Mail::assertNothingSent();
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $user->id,
            'outcome' => EmailLog::OUTCOME_SKIPPED,
            'reason' => DigestSkipReason::ALREADY_SENT,
        ]);
    }

    public function test_digest_run_logs_skip_reasons_for_disabled_window_and_mismatch(): void
    {
        Mail::fake();

        $schoolA = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $schoolB = School::factory()->create(['name' => 'South High', 'code' => 'SH']);
        $role = Role::factory()->create(['name' => 'Principal']);

        $disabled = User::factory()->disabled()->create(['email' => 'disabled@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $disabled->id,
            'role_id' => $role->id,
            'school_id' => $schoolA->id,
            'is_active' => true,
        ]);

        $outside = User::factory()->create(['email' => 'later@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $outside->id,
            'role_id' => $role->id,
            'school_id' => $schoolA->id,
            'is_active' => true,
        ]);
        $this->openInstance('Far away', '2026-03-20', $schoolA, $role);

        $mismatch = User::factory()->create(['email' => 'mismatch@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $mismatch->id,
            'role_id' => $role->id,
            'school_id' => $schoolB->id,
            'is_active' => true,
        ]);

        $idle = User::factory()->create(['email' => 'idle@example.org']);

        app(ReminderDigestService::class)->sendDailyDigests();

        Mail::assertNothingSent();
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $disabled->id,
            'outcome' => EmailLog::OUTCOME_SKIPPED,
            'reason' => DigestSkipReason::DISABLED,
        ]);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $outside->id,
            'outcome' => EmailLog::OUTCOME_SKIPPED,
            'reason' => DigestSkipReason::DUE_DATE_OUTSIDE_WINDOW,
        ]);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $mismatch->id,
            'outcome' => EmailLog::OUTCOME_SKIPPED,
            'reason' => DigestSkipReason::ROLE_OR_SCHOOL_MISMATCH,
        ]);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $idle->id,
            'outcome' => EmailLog::OUTCOME_SKIPPED,
            'reason' => DigestSkipReason::NO_QUALIFYING_TASKS,
        ]);
        $this->assertDatabaseCount('dc_digest_send_log', 0);
    }

    public function test_mailer_failure_logs_error_and_continues_remaining_users(): void
    {
        $this->useSelectiveFailMailer();

        $school = School::factory()->create(['code' => 'NH']);
        $role = Role::factory()->create();

        $failing = User::factory()->create(['email' => 'fail@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $failing->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $ok = User::factory()->create(['email' => 'ok@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $ok->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $this->openInstance('Due soon', '2026-03-12', $school, $role);

        $result = app(ReminderDigestService::class)->sendDailyDigests();

        $this->assertSame(1, $result['emails']);
        $this->assertSame(1, $result['failed']);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $failing->id,
            'outcome' => EmailLog::OUTCOME_FAILED,
        ]);
        $this->assertDatabaseMissing('dc_digest_send_log', [
            'user_id' => $failing->id,
        ]);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $ok->id,
            'outcome' => EmailLog::OUTCOME_SENT,
        ]);
        $this->assertDatabaseHas('dc_digest_send_log', [
            'user_id' => $ok->id,
        ]);
    }

    public function test_dry_run_does_not_write_email_log(): void
    {
        Mail::fake();

        [$user, $school, $role] = $this->completer();
        $this->openInstance('Tomorrow', '2026-03-11', $school, $role);

        $result = app(ReminderDigestService::class)->sendDailyDigests(dryRun: true);

        $this->assertSame(1, $result['emails']);
        $this->assertDatabaseCount('dc_email_log', 0);
        $this->assertDatabaseCount('dc_digest_send_log', 0);
        Mail::assertNothingSent();
        $this->assertNotNull($user);
    }

    public function test_mark_unread_keeps_article_read_history(): void
    {
        $user = User::factory()->create();
        $article = Article::factory()->create(['title' => 'History stays']);

        $this->actingAs($user)
            ->get(route('articles.show', $article))
            ->assertOk();

        $this->actingAs($user)
            ->post(route('articles.unread', $article))
            ->assertRedirect(route('articles.index'));

        $this->assertDatabaseMissing('dc_article_read', [
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('dc_article_read_event', [
            'article_id' => $article->id,
            'user_id' => $user->id,
            'event' => ArticleReadEvent::EVENT_READ,
        ]);
        $this->assertDatabaseHas('dc_article_read_event', [
            'article_id' => $article->id,
            'user_id' => $user->id,
            'event' => ArticleReadEvent::EVENT_UNREAD,
        ]);
    }

    public function test_migration_copies_existing_article_reads_into_history(): void
    {
        $user = User::factory()->create();
        $article = Article::factory()->create();

        Schema::dropIfExists('dc_article_read_event');
        DB::table('migrations')
            ->where('migration', '2026_12_19_230029_create_dc_article_read_event_table')
            ->delete();
        ArticleRead::query()->create([
            'article_id' => $article->id,
            'user_id' => $user->id,
            'read_at' => now()->subDay(),
        ]);

        Artisan::call('migrate', [
            '--path' => 'database/migrations/2026_12_19_230029_create_dc_article_read_event_table.php',
        ]);

        $this->assertDatabaseHas('dc_article_read_event', [
            'article_id' => $article->id,
            'user_id' => $user->id,
            'event' => ArticleReadEvent::EVENT_READ,
        ]);
    }

    public function test_guest_is_redirected_from_activity_logs(): void
    {
        $this->get(route('admin.email-log.index'))->assertRedirect();
        $this->get(route('admin.article-reads.index'))->assertRedirect();
    }

    public function test_non_elevated_roles_cannot_open_activity_logs(): void
    {
        $reader = User::factory()->create();
        $manager = User::factory()->districtManager()->create();
        $viewer = User::factory()->districtView()->create();

        foreach ([$reader, $manager, $viewer] as $user) {
            $this->actingAs($user)->get(route('admin.email-log.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.email-log.export'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.article-reads.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.article-reads.export'))->assertForbidden();
        }
    }

    public function test_district_admin_can_filter_email_log_and_export_csv(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $target = User::factory()->create([
            'first_name' => 'Pat',
            'last_name' => 'Lee',
            'email' => 'pat.lee@example.org',
        ]);
        $other = User::factory()->create(['email' => 'other@example.org']);

        EmailLog::query()->create([
            'user_id' => $target->id,
            'recipient_email' => $target->email,
            'digest_date' => '2026-03-10',
            'occurred_at' => now(),
            'outcome' => EmailLog::OUTCOME_SKIPPED,
            'reason' => DigestSkipReason::NO_QUALIFYING_TASKS,
        ]);
        EmailLog::query()->create([
            'user_id' => $other->id,
            'recipient_email' => $other->email,
            'digest_date' => '2026-03-09',
            'occurred_at' => now()->subDay(),
            'outcome' => EmailLog::OUTCOME_SENT,
            'subject' => 'Pending Tasks',
            'task_line_count' => 2,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.email-log.index', [
                'user_id' => $target->id,
                'date_from' => '2026-03-10',
                'date_to' => '2026-03-10',
                'outcome' => 'skipped',
            ]))
            ->assertOk()
            ->assertSee('Pat Lee', false)
            ->assertSee('No qualifying tasks', false)
            ->assertDontSee('Pending Tasks', false)
            ->assertSee('dc-table--stack', false);

        $csv = $this->actingAs($admin)
            ->get(route('admin.email-log.export', [
                'user_id' => $target->id,
                'outcome' => 'skipped',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('pat.lee@example.org', $csv);
        $this->assertStringContainsString('No qualifying tasks', $csv);
        $this->assertStringNotContainsString('other@example.org', $csv);
    }

    public function test_user_page_links_to_that_users_email_log_for_district_admin_only(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $manager = User::factory()->districtManager()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.show', $target))
            ->assertOk()
            ->assertSee(route('admin.email-log.index', ['user_id' => $target->id], false), false);

        $this->actingAs($manager)
            ->get(route('admin.users.show', $target))
            ->assertOk()
            ->assertDontSee('Email log', false);
    }

    public function test_article_read_logs_by_user_and_article_include_unread_audience(): void
    {
        $admin = User::factory()->districtAdmin()->create([
            'first_name' => 'Ada',
            'last_name' => 'Admin',
        ]);
        $reader = User::factory()->create([
            'first_name' => 'Riley',
            'last_name' => 'Reader',
            'email' => 'riley@example.org',
        ]);
        $unread = User::factory()->create([
            'first_name' => 'Una',
            'last_name' => 'Unread',
            'email' => 'una@example.org',
        ]);
        $article = Article::factory()->create(['title' => 'Campus notice']);

        app(ArticleService::class)->markRead($article, $reader);
        app(ArticleService::class)->markUnread($article, $reader);

        $this->actingAs($admin)
            ->get(route('admin.article-reads.index', [
                'view' => 'user',
                'user_id' => $reader->id,
            ]))
            ->assertOk()
            ->assertSee('Campus notice', false)
            ->assertSee('Yes', false);

        $this->actingAs($admin)
            ->get(route('admin.article-reads.index', [
                'view' => 'article',
                'article_id' => $article->id,
            ]))
            ->assertOk()
            ->assertSee('Riley Reader', false)
            ->assertSee('Una Unread', false)
            ->assertSee('una@example.org', false);

        $userCsv = $this->actingAs($admin)
            ->get(route('admin.article-reads.export', [
                'view' => 'user',
                'user_id' => $reader->id,
            ]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Campus notice', $userCsv);
        $this->assertStringContainsString('yes', $userCsv);

        $articleCsv = $this->actingAs($admin)
            ->get(route('admin.article-reads.export', [
                'view' => 'article',
                'article_id' => $article->id,
            ]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('riley@example.org', $articleCsv);
        $this->assertStringContainsString('una@example.org', $articleCsv);
        $this->assertStringContainsString('not_read', $articleCsv);
        $this->assertNotNull($unread);
    }

    public function test_article_read_log_unread_audience_includes_users_in_any_selected_role(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $school = School::factory()->create(['name' => 'East High', 'code' => 'EH']);
        $principalRole = Role::factory()->create(['name' => 'Principal Audience']);
        $counselorRole = Role::factory()->create(['name' => 'Counselor Audience']);
        $teacherRole = Role::factory()->create(['name' => 'Teacher Audience']);
        $principal = User::factory()->create([
            'first_name' => 'Pat',
            'last_name' => 'Principal',
            'email' => 'pat.principal@example.org',
        ]);
        $counselor = User::factory()->create([
            'first_name' => 'Casey',
            'last_name' => 'Counselor',
            'email' => 'casey.counselor@example.org',
        ]);
        $teacher = User::factory()->create([
            'first_name' => 'Terry',
            'last_name' => 'Teacher',
            'email' => 'terry.teacher@example.org',
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $principal->id,
            'role_id' => $principalRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $counselor->id,
            'role_id' => $counselorRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $teacher->id,
            'role_id' => $teacherRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $article = Article::factory()->forRoles($principalRole, $counselorRole)->create([
            'title' => 'Leadership briefing',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.article-reads.index', [
                'view' => 'article',
                'article_id' => $article->id,
            ]))
            ->assertOk()
            ->assertSee('Counselor Audience, Principal Audience', false)
            ->assertSee('pat.principal@example.org', false)
            ->assertSee('casey.counselor@example.org', false)
            ->assertDontSee('terry.teacher@example.org', false);
    }

    public function test_email_log_date_filter_includes_manual_notifications_by_occurred_at(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $recipient = User::factory()->create([
            'first_name' => 'Morgan',
            'last_name' => 'Mail',
            'email' => 'morgan.mail@example.org',
        ]);
        EmailLog::query()->create([
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'digest_date' => null,
            'occurred_at' => now(),
            'outcome' => EmailLog::OUTCOME_SENT,
            'subject' => 'Please call the office',
        ]);
        EmailLog::query()->create([
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'digest_date' => '2026-03-09',
            'occurred_at' => now()->subDay(),
            'outcome' => EmailLog::OUTCOME_SENT,
            'subject' => 'Pending Tasks',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.email-log.index', [
                'user_id' => $recipient->id,
                'date_from' => '2026-03-10',
                'date_to' => '2026-03-10',
            ]))
            ->assertOk()
            ->assertSee('Please call the office', false)
            ->assertDontSee('Pending Tasks', false);
    }

    public function test_invalid_email_log_filter_returns_validation_error(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->from(route('admin.email-log.index'))
            ->get(route('admin.email-log.index', ['outcome' => 'maybe']))
            ->assertRedirect(route('admin.email-log.index'))
            ->assertSessionHasErrors('outcome');
    }

    /**
     * @return array{0: User, 1: School, 2: Role}
     */
    private function completer(): array
    {
        $school = School::factory()->create(['name' => 'North High', 'code' => 'NH']);
        $role = Role::factory()->create(['name' => 'Completer']);
        $user = User::factory()->create(['email' => 'principal@example.org']);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        return [$user, $school, $role];
    }

    private function openInstance(string $title, string $dueDate, School $school, Role $role): TaskInstance
    {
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

    private function useSelectiveFailMailer(): void
    {
        config([
            'mail.default' => 'selective_fail',
            'mail.mailers.selective_fail' => [
                'transport' => 'selective_fail',
            ],
        ]);

        Mail::extend('selective_fail', function () {
            return new class implements TransportInterface
            {
                public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
                {
                    $envelope ??= Envelope::create($message);
                    foreach ($envelope->getRecipients() as $recipient) {
                        if ($recipient->getAddress() === 'fail@example.org') {
                            throw new TransportException('Mailbox rejected');
                        }
                    }

                    return new SentMessage($message, $envelope);
                }

                public function __toString(): string
                {
                    return 'selective_fail';
                }
            };
        });

        Mail::purge('selective_fail');
    }
}
