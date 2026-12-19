<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Branding;
use App\Services\Notifications\ManualUserNotificationService;
use App\Support\ManualUserNotificationMessage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class ManualUserNotificationController extends Controller
{
    public const SESSION_KEY = 'manual_user_notification';

    public function create(Request $request, Branding $branding): View
    {
        $draft = $this->draft($request);
        $selectedUserId = old('user_id', $draft['user_id'] ?? $this->requestedUserId($request));

        return view('admin.notifications.create', [
            'branding' => $branding,
            'recipients' => $this->activeRecipients(),
            'selectedUserId' => $selectedUserId !== null ? (int) $selectedUserId : null,
            'subject' => old('subject', $draft['subject'] ?? ''),
            'message' => old('message', $draft['message'] ?? ''),
        ]);
    }

    public function review(Request $request): RedirectResponse
    {
        $validated = $this->validatedDraft($request);
        $recipient = User::query()->findOrFail($validated['user_id']);

        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $recipient->id,
            'subject' => $validated['subject'],
            'message' => ManualUserNotificationMessage::normalize($validated['message']),
        ]);

        return redirect()->route('admin.notifications.confirm');
    }

    public function confirm(Request $request, Branding $branding): View|RedirectResponse
    {
        $draft = $this->draft($request);
        if ($draft === null) {
            return redirect()->route('admin.notifications.create');
        }

        $recipient = User::query()->find($draft['user_id']);
        if (! $recipient || $recipient->is_disabled) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()
                ->route('admin.notifications.create')
                ->withErrors(['user_id' => 'Choose an active user.']);
        }

        return view('admin.notifications.confirm', [
            'branding' => $branding,
            'recipient' => $recipient,
            'subject' => $draft['subject'],
            'message' => $draft['message'],
        ]);
    }

    public function send(Request $request, ManualUserNotificationService $notifications): RedirectResponse
    {
        $request->validate([
            'confirmed' => ['accepted'],
        ], [
            'confirmed.accepted' => 'Confirm the send before the email goes out.',
        ]);

        $draft = $this->draft($request);
        if ($draft === null) {
            return redirect()->route('admin.notifications.create');
        }

        $recipient = User::query()->find($draft['user_id']);
        if (! $recipient || $recipient->is_disabled) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()
                ->route('admin.notifications.create')
                ->withErrors(['user_id' => 'Choose an active user.']);
        }

        $subject = $draft['subject'];
        $message = ManualUserNotificationMessage::normalize($draft['message']);

        try {
            $notifications->send($recipient, $subject, $message);
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('admin.notifications.confirm')
                ->withErrors(['send' => $e->getMessage()]);
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()
            ->route('admin.notifications.create', ['user' => $recipient->id])
            ->with('status', 'Notification sent to '.$recipient->email.'.');
    }

    /**
     * @return Collection<int, User>
     */
    private function activeRecipients(): Collection
    {
        return User::query()
            ->active()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'email', 'display_name']);
    }

    private function requestedUserId(Request $request): ?int
    {
        $userId = $request->integer('user');
        if ($userId < 1) {
            return null;
        }

        $user = User::query()->active()->find($userId);

        return $user?->id;
    }

    /**
     * @return array{user_id: int, subject: string, message: string}|null
     */
    private function draft(Request $request): ?array
    {
        $draft = $request->session()->get(self::SESSION_KEY);
        if (! is_array($draft)) {
            return null;
        }

        if (! isset($draft['user_id'], $draft['subject'], $draft['message'])) {
            return null;
        }

        return [
            'user_id' => (int) $draft['user_id'],
            'subject' => (string) $draft['subject'],
            'message' => (string) $draft['message'],
        ];
    }

    /**
     * @return array{user_id: int, subject: string, message: string}
     */
    private function validatedDraft(Request $request): array
    {
        $validated = $request->validate([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('dc_user', 'id')->where('is_disabled', 0),
            ],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:10000'],
        ], [
            'user_id.required' => 'Choose a user.',
            'user_id.exists' => 'Choose an active user.',
            'subject.required' => 'Enter a subject.',
            'message.required' => 'Enter a message.',
        ]);

        return [
            'user_id' => (int) $validated['user_id'],
            'subject' => trim($validated['subject']),
            'message' => $validated['message'],
        ];
    }
}
