<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Branding;
use App\Services\Notifications\DigestAssembler;
use App\Services\Notifications\ReminderDigestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class UserDailyNotificationController extends Controller
{
    public function confirm(User $user, Branding $branding, DigestAssembler $assembler): View|RedirectResponse
    {
        if ($user->is_disabled) {
            return redirect()
                ->route('admin.users.show', $user)
                ->withErrors(['notification' => 'Disabled users cannot receive the daily notification.']);
        }

        $evaluation = $assembler->evaluateForManualSend($user);

        return view('admin.users.notification-confirm', [
            'branding' => $branding,
            'user' => $user,
            'hasDigestLines' => $evaluation['digest'] !== null,
        ]);
    }

    public function send(
        Request $request,
        User $user,
        DigestAssembler $assembler,
        ReminderDigestService $digests,
    ): RedirectResponse {
        $request->validate([
            'confirmed' => ['accepted'],
        ], [
            'confirmed.accepted' => 'Confirm the send before the daily notification goes out.',
        ]);

        if ($user->is_disabled) {
            return redirect()
                ->route('admin.users.show', $user)
                ->withErrors(['notification' => 'Disabled users cannot receive the daily notification.']);
        }

        $evaluation = $assembler->evaluateForManualSend($user);
        if ($evaluation['digest'] === null) {
            return redirect()
                ->route('admin.users.show', $user)
                ->withErrors(['notification' => 'This user has no qualifying daily notification lines, so no email was sent.']);
        }

        try {
            $digests->sendManualDigest($evaluation['digest']);
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('admin.users.notification.confirm', $user)
                ->withErrors(['send' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.users.show', $user)
            ->with('status', 'Daily notification sent to '.$user->email.'.');
    }
}
