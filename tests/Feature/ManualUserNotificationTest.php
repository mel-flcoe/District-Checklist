<?php

namespace Tests\Feature;

use App\Mail\ManualUserNotificationMail;
use App\Mail\ReminderDigestMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Mail;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ManualUserNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_the_send_form(): void
    {
        $this->get(route('admin.notifications.create'))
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
    public function test_non_admin_cannot_open_or_send_a_notification(callable $makeUser): void
    {
        $actor = $makeUser();
        $recipient = User::factory()->create();

        $this->actingAs($actor)
            ->get(route('admin.notifications.create'))
            ->assertForbidden();

        $this->actingAs($actor)
            ->post(route('admin.notifications.review'), [
                'user_id' => $recipient->id,
                'subject' => 'Hello',
                'message' => 'Please check this.',
            ])
            ->assertForbidden();

        $this->actingAs($actor)
            ->post(route('admin.notifications.send'), ['confirmed' => '1'])
            ->assertForbidden();
    }

    public function test_district_manager_does_not_see_the_send_action(): void
    {
        $manager = User::factory()->districtManager()->create();
        $recipient = User::factory()->create([
            'first_name' => 'Pat',
            'last_name' => 'Lee',
        ]);

        $this->actingAs($manager)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Send notification');

        $this->actingAs($manager)
            ->get(route('admin.users.show', $recipient))
            ->assertOk()
            ->assertDontSee('Send notification');
    }

    public function test_district_admin_sees_the_send_action_and_form(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $recipient = User::factory()->create([
            'first_name' => 'Pat',
            'last_name' => 'Lee',
            'email' => 'pat.lee@example.com',
        ]);
        $disabled = User::factory()->disabled()->create([
            'first_name' => 'Cy',
            'last_name' => 'Baker',
            'email' => 'cy.baker@example.com',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Send notification');

        $this->actingAs($admin)
            ->get(route('admin.users.show', $recipient))
            ->assertOk()
            ->assertSee('Send notification')
            ->assertSee(route('admin.notifications.create', ['user' => $recipient->id]), false);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $disabled))
            ->assertOk()
            ->assertDontSee('Send notification');

        $form = $this->actingAs($admin)
            ->get(route('admin.notifications.create', ['user' => $recipient->id]))
            ->assertOk()
            ->assertSee('Send notification')
            ->assertSee('pat.lee@example.com')
            ->assertSee('name="viewport"', false);

        $form->assertDontSee('cy.baker@example.com');
        $this->assertStringContainsString('value="'.$recipient->id.'"', $form->getContent());
        $this->assertStringNotContainsString('value="'.$disabled->id.'"', $form->getContent());
    }

    public function test_review_then_confirm_sends_one_email_to_the_user_address(): void
    {
        Mail::fake();

        $admin = User::factory()->districtAdmin()->create();
        $recipient = User::factory()->create([
            'email' => 'lee.pat@example.com',
            'display_name' => 'Pat Lee',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.notifications.review'), [
                'user_id' => $recipient->id,
                'subject' => 'Please review Friday',
                'message' => "See http://example.org/tasks\nThanks.",
            ])
            ->assertRedirect(route('admin.notifications.confirm'));

        $this->actingAs($admin)
            ->get(route('admin.notifications.confirm'))
            ->assertOk()
            ->assertSee('lee.pat@example.com')
            ->assertSee('Please review Friday')
            ->assertSee('https://example.org/tasks')
            ->assertDontSee('http://example.org/tasks')
            ->assertSee('onsubmit="return confirm(', false)
            ->assertSee('name="confirmed"', false);

        $this->actingAs($admin)
            ->post(route('admin.notifications.send'), ['confirmed' => '1'])
            ->assertRedirect(route('admin.notifications.create', ['user' => $recipient->id]));

        $this->actingAs($admin)
            ->get(route('admin.notifications.create', ['user' => $recipient->id]))
            ->assertOk()
            ->assertSee('Notification sent to lee.pat@example.com.');

        Mail::assertSent(ManualUserNotificationMail::class, function (ManualUserNotificationMail $mail) use ($recipient) {
            return $mail->hasTo($recipient->email)
                && $mail->envelope()->subject === 'Please review Friday'
                && $mail->body === "See https://example.org/tasks\nThanks.";
        });
        Mail::assertSentCount(1);
        Mail::assertNotSent(ReminderDigestMail::class);
        $this->assertDatabaseCount('dc_digest_send_log', 0);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'digest_date' => null,
            'outcome' => 'sent',
            'subject' => 'Please review Friday',
            'reason' => null,
        ]);
    }

    public function test_rendered_email_uses_branding_https_links_and_escapes_html(): void
    {
        config(['app.url' => 'http://district-checklist.test']);

        $recipient = User::factory()->make([
            'display_name' => 'Pat <script>alert(1)</script>',
            'email' => 'pat.lee@example.com',
        ]);

        $html = (new ManualUserNotificationMail(
            recipient: $recipient,
            subjectLine: 'Hello <b>team</b>',
            body: "Open http://example.org/help\n<script>alert('xss')</script>",
        ))->render();

        $this->assertStringContainsString('Hello &lt;b&gt;team&lt;/b&gt;', $html);
        $this->assertStringContainsString('Pat &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('href="https://example.org/help"', $html);
        $this->assertStringNotContainsString('http://example.org/help', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString("<script>alert('xss')</script>", $html);
        $this->assertStringContainsString('https://', $html);
        $this->assertStringNotContainsString('src="http://', $html);
    }

    public function test_disabled_user_cannot_be_selected_or_sent(): void
    {
        Mail::fake();

        $admin = User::factory()->districtAdmin()->create();
        $disabled = User::factory()->disabled()->create([
            'email' => 'disabled.user@example.com',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.notifications.create'))
            ->post(route('admin.notifications.review'), [
                'user_id' => $disabled->id,
                'subject' => 'Hello',
                'message' => 'Please check this.',
            ])
            ->assertRedirect(route('admin.notifications.create'))
            ->assertSessionHasErrors(['user_id' => 'Choose an active user.']);

        Mail::assertNothingSent();
    }

    public function test_user_disabled_after_review_is_not_sent(): void
    {
        Mail::fake();

        $admin = User::factory()->districtAdmin()->create();
        $recipient = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.notifications.review'), [
                'user_id' => $recipient->id,
                'subject' => 'Hello',
                'message' => 'Please check this.',
            ])
            ->assertRedirect(route('admin.notifications.confirm'));

        $recipient->is_disabled = true;
        $recipient->save();

        $this->actingAs($admin)
            ->post(route('admin.notifications.send'), ['confirmed' => '1'])
            ->assertRedirect(route('admin.notifications.create'))
            ->assertSessionHasErrors(['user_id' => 'Choose an active user.']);

        Mail::assertNothingSent();
    }

    public function test_send_without_confirmation_is_rejected(): void
    {
        Mail::fake();

        $admin = User::factory()->districtAdmin()->create();
        $recipient = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.notifications.review'), [
                'user_id' => $recipient->id,
                'subject' => 'Hello',
                'message' => 'Please check this.',
            ])
            ->assertRedirect(route('admin.notifications.confirm'));

        $this->actingAs($admin)
            ->from(route('admin.notifications.confirm'))
            ->post(route('admin.notifications.send'))
            ->assertRedirect(route('admin.notifications.confirm'))
            ->assertSessionHasErrors(['confirmed' => 'Confirm the send before the email goes out.']);

        Mail::assertNothingSent();
    }

    public function test_failed_send_shows_the_mailer_error_and_can_be_retried(): void
    {
        $admin = User::factory()->districtAdmin()->create();
        $recipient = User::factory()->create([
            'email' => 'retry.user@example.com',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.notifications.review'), [
                'user_id' => $recipient->id,
                'subject' => 'Retry subject',
                'message' => 'Retry body',
            ])
            ->assertRedirect(route('admin.notifications.confirm'));

        $attempts = 0;
        Mail::shouldReceive('to')
            ->twice()
            ->with('retry.user@example.com')
            ->andReturnUsing(function () use (&$attempts) {
                $attempts++;
                $pending = Mockery::mock(PendingMail::class);
                if ($attempts === 1) {
                    $pending->shouldReceive('send')->once()->andThrow(new RuntimeException('Mailbox unavailable'));
                } else {
                    $pending->shouldReceive('send')->once()->andReturnNull();
                }

                return $pending;
            });

        $this->actingAs($admin)
            ->post(route('admin.notifications.send'), ['confirmed' => '1'])
            ->assertRedirect(route('admin.notifications.confirm'));

        $this->actingAs($admin)
            ->get(route('admin.notifications.confirm'))
            ->assertOk()
            ->assertSee('Mailbox unavailable')
            ->assertSee('Retry subject')
            ->assertSee('Retry body');

        $this->actingAs($admin)
            ->post(route('admin.notifications.send'), ['confirmed' => '1'])
            ->assertRedirect(route('admin.notifications.create', ['user' => $recipient->id]));

        $this->actingAs($admin)
            ->get(route('admin.notifications.create', ['user' => $recipient->id]))
            ->assertOk()
            ->assertSee('Notification sent to retry.user@example.com.');

        $this->assertSame(2, $attempts);
        $this->assertDatabaseCount('dc_digest_send_log', 0);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'outcome' => 'failed',
            'subject' => 'Retry subject',
            'reason' => 'Mailbox unavailable',
        ]);
        $this->assertDatabaseHas('dc_email_log', [
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'outcome' => 'sent',
            'subject' => 'Retry subject',
            'reason' => null,
        ]);
        $this->assertDatabaseCount('dc_email_log', 2);
    }

    public function test_review_requires_user_subject_and_message(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->from(route('admin.notifications.create'))
            ->post(route('admin.notifications.review'), [])
            ->assertRedirect(route('admin.notifications.create'))
            ->assertSessionHasErrors([
                'user_id' => 'Choose a user.',
                'subject' => 'Enter a subject.',
                'message' => 'Enter a message.',
            ]);
    }
}
