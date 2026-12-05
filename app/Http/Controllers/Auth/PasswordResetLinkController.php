<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Inactive accounts never get a link. The answer is the same whether or not
        // the email belongs to an account, so the form cannot be used to find out
        // who has one.
        $user = User::where('email', $request->input('email'))->first();
        if ($user && $user->is_active !== false) {
            Password::sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', __('If that email belongs to an account, a password reset link has been sent to it. The link expires in :minutes minutes.', [
            'minutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
        ]));
    }
}
