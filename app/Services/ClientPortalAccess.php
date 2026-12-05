<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Firm;
use App\Models\User;
use App\Notifications\PortalAccessInvite;
use App\Support\ClientPortal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Client portal logins. A client gets a login only when staff give portal access.
 * The client chooses their own password through an emailed link: no password is
 * generated for them, shown on screen or sent by email.
 */
class ClientPortalAccess
{
    public const NONE = 'none';
    public const ACTIVE = 'active';
    public const BLOCKED = 'blocked';

    public function status(Client $client): string
    {
        $user = $client->user;
        if (! $user) {
            return self::NONE;
        }

        return $user->is_active === false ? self::BLOCKED : self::ACTIVE;
    }

    /** Why access cannot be given now, or null when it can. */
    public function cannotGrantReason(Client $client): ?string
    {
        if ($client->user_id && $client->user) {
            return 'This client already has portal access.';
        }
        if ($client->is_banned) {
            return 'This client is banned. Unban the client first.';
        }
        $email = trim((string) $client->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Add a valid email address to the client first: the portal invitation is sent there.';
        }
        if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
            return 'Another login already uses this email address. Use a different email for this client.';
        }

        return null;
    }

    /** Create the login (no usable password yet) and link it to the client. */
    public function grant(Client $client): User
    {
        if ($reason = $this->cannotGrantReason($client)) {
            throw new RuntimeException($reason);
        }

        return DB::transaction(function () use ($client) {
            $user = User::create([
                'name' => $client->name,
                'username' => UserCreationService::clientUsername($client->name),
                'email' => trim($client->email),
                'phone' => $client->phone ?: null,
                // Random and never shown: the client sets a real password from the invitation.
                'password' => Hash::make(Str::random(64)),
                'department' => 'Client',
                'notes' => 'Client portal login for client ' . ($client->client_code ?: $client->id),
                'firm_id' => $client->firm_id,
                'is_active' => true,
            ]);

            $this->withTeam($client->firm_id, fn () => $user->assignRole(ClientPortal::ROLE));

            $client->forceFill(['user_id' => $user->id])->save();
            $client->setRelation('user', $user);

            return $user;
        });
    }

    /**
     * Email the client a link to set (or reset) their password.
     *
     * @throws RuntimeException when email is not set up or sending fails
     */
    public function sendInvite(Client $client): void
    {
        $user = $client->user;
        if (! $user) {
            throw new RuntimeException('This client has no portal access yet.');
        }
        if ($user->is_active === false || $client->is_banned) {
            throw new RuntimeException('Portal access is blocked. Unblock it before sending a link.');
        }
        // The reset link is matched by email only: never send one while another
        // login (e.g. in another firm) shares this address.
        if (User::whereRaw('LOWER(email) = ?', [mb_strtolower((string) $user->email)])->whereKeyNot($user->id)->exists()) {
            throw new RuntimeException('Another login uses this email address, so a password link cannot be sent safely. Give this client a different email first.');
        }
        if (! EmailConfigurationService::isEmailConfigured()) {
            throw new RuntimeException('Email is not set up yet (Settings > Global Config > Email), so the link cannot be sent.');
        }

        try {
            EmailConfigurationService::configureEmailSettings();
            $token = Password::broker()->createToken($user);
            // Only a reset that follows this invitation confirms the email (see NewPasswordController).
            $user->forceFill(['portal_invited_at' => now()])->save();
            $firmName = (string) optional(Firm::find($client->firm_id))->name;
            $user->notify(new PortalAccessInvite($token, $firmName));
        } catch (\Throwable $e) {
            Log::error('Client portal invite failed: ' . $e->getMessage(), ['client_id' => $client->id]);
            throw new RuntimeException('The email could not be sent. Check the email settings and try again.');
        }
    }

    public function block(Client $client): void
    {
        $client->user?->forceFill(['is_active' => false, 'portal_invited_at' => null])->save();
    }

    public function unblock(Client $client): void
    {
        $client->user?->forceFill(['is_active' => true])->save();
    }

    /**
     * Keep the login's name, phone and email in step with the client record.
     * Returns a warning when the new email could not be copied to the login.
     */
    public function syncFromClient(Client $client): ?string
    {
        $user = $client->user;
        if (! $user || ! ClientPortal::isPortalUser($user->id)) {
            return null; // staff logins are managed in User Management
        }

        $user->name = $client->name;
        $user->phone = $client->phone ?: $user->phone;

        $warning = null;
        $email = trim((string) $client->email);
        if ($email !== '' && mb_strtolower($email) !== mb_strtolower((string) $user->email)) {
            $taken = User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->whereKeyNot($user->id)->exists();
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $taken) {
                $warning = 'The portal login keeps its old email because the new one is already used by another login.';
            } else {
                // A reset link sent to the old address must not work any more.
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                $user->email = $email;
                $user->email_verified_at = null; // confirmed again when the client uses a new link
                $user->portal_invited_at = null;
            }
        }
        $user->save();

        return $warning;
    }

    /** The client is being deleted: remove a portal-only login, otherwise just unlink it. */
    public function onClientDeleted(Client $client): void
    {
        $user = $client->user;
        if (! $user) {
            return;
        }
        if (ClientPortal::isPortalUser($user->id)
            && ! Client::withoutGlobalScopes()->where('user_id', $user->id)->whereKeyNot($client->id)->exists()) {
            try {
                $user->delete();
            } catch (\Throwable $e) {
                // Still referenced elsewhere (e.g. activity records): block it instead.
                $user->forceFill(['is_active' => false])->save();
            }
        }
        $client->forceFill(['user_id' => null])->saveQuietly();
    }

    private function withTeam($firmId, callable $callback)
    {
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($firmId);
        try {
            return $callback();
        } finally {
            setPermissionsTeamId($previous);
        }
    }
}
