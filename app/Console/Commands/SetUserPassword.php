<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Set a user's password from the command line (asks for it without echoing),
 * e.g. when the admin password is unknown. Also marks the email as verified
 * and clears any login lockout for that username.
 */
class SetUserPassword extends Command
{
    protected $signature = 'user:password {username : Login username, e.g. admin}';

    protected $description = 'Set a new password for a user (prompted, not echoed)';

    public function handle(): int
    {
        $user = User::where('username', $this->argument('username'))->first();

        if (! $user) {
            $this->error('No user with that username.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('New password (min 8 characters)');
        if (Str::length($password) < 8) {
            $this->error('Password must be at least 8 characters.');

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret('Type it again')) {
            $this->error('The two passwords do not match.');

            return self::FAILURE;
        }

        $user->forceFill([
            'password' => Hash::make($password),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        // Clear failed-login lockouts for this username (any IP).
        foreach (['127.0.0.1', '::1'] as $ip) {
            RateLimiter::clear(Str::transliterate(Str::lower($user->username).'|'.$ip));
        }

        $this->info("Password updated for {$user->username}. You can log in now.");

        return self::SUCCESS;
    }
}
