<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EntraOidcClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class EntraOidcController extends Controller
{
    public function redirect(Request $request, EntraOidcClient $entra): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('entra_oauth_state', $state);

        try {
            return redirect()->away($entra->authorizeUrl($state));
        } catch (RuntimeException $e) {
            return redirect()
                ->route('home')
                ->with('error', $e->getMessage());
        }
    }

    public function callback(Request $request, EntraOidcClient $entra): RedirectResponse|View
    {
        $expectedState = $request->session()->pull('entra_oauth_state');
        $state = $request->query('state');

        if (! $expectedState || ! is_string($state) || ! hash_equals($expectedState, $state)) {
            return view('auth.denied', [
                'message' => 'Invalid sign-in state. Please try again.',
            ]);
        }

        if ($request->query('error')) {
            return view('auth.denied', [
                'message' => 'Sign-in was cancelled or failed at Microsoft Entra.',
            ]);
        }

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return view('auth.denied', [
                'message' => 'Missing authorization code from Entra.',
            ]);
        }

        try {
            $tokens = $entra->exchangeCode($code);
            $email = $entra->emailFromClaims($tokens['claims']);
        } catch (Throwable $e) {
            report($e);

            return view('auth.denied', [
                'message' => 'Could not complete Entra sign-in. Contact a district admin if this continues.',
            ]);
        }

        if (! $email) {
            return view('auth.denied', [
                'message' => 'Entra did not return an email claim. Contact a district admin.',
            ]);
        }

        // Bind by email only — never store or require Entra object ID on dc_user.
        $user = User::findActiveByEmail($email);

        if (! $user) {
            return view('auth.denied', [
                'message' => 'No active District Checklist account matches '.$email.'. Contact a district admin.',
            ]);
        }

        $user->syncDirectoryProfileFromEntra($entra->directoryProfileFromLogin($tokens));

        Auth::login($user, remember: false);
        $request->session()->regenerate();

        return redirect()->intended(route($user->postLoginRouteName()));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
