<?php

namespace App\Services;

use App\Models\Firm;
use App\Models\Partner;
use App\Models\User;
use App\Notifications\PartnerAccessInvite;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use RuntimeException;

/**
 * Partner logins. The partner chooses their own password through an emailed
 * link: no password is generated for them, shown on screen or sent by email.
 */
class PartnerAccess
{
    /**
     * Email the partner's login a link to set (or reset) its password.
     *
     * @throws RuntimeException with a message staff can act on
     */
    public function sendInvite(Partner $partner): void
    {
        $user = $partner->user;
        if (! $user) {
            throw new RuntimeException('This partner has no user account.');
        }
        if ($partner->is_banned || $user->is_active === false) {
            throw new RuntimeException('This partner is banned. Unban the partner before sending a link.');
        }

        $email = trim((string) $user->email);
        if (! $this->isRealEmail($email)) {
            // The login was created without an email (name@partner placeholder): take
            // the person in charge's email once staff have added it to the partner.
            $inchargeEmail = trim((string) $partner->incharge_email);
            if (! $this->isRealEmail($inchargeEmail)) {
                throw new RuntimeException("The partner's login has no real email address. Add the person in charge's email to the partner, then send the link from the partner page.");
            }
            if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($inchargeEmail)])->whereKeyNot($user->id)->exists()) {
                throw new RuntimeException('Another login uses the person in charge\'s email address, so a password link cannot be sent safely. Give this partner a different email first.');
            }
            $user->forceFill(['email' => $inchargeEmail, 'email_verified_at' => null])->save();
            $email = $inchargeEmail;
        }
        // The reset link is matched by email only: never send one while another
        // login (e.g. in another firm) shares this address.
        if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->whereKeyNot($user->id)->exists()) {
            throw new RuntimeException('Another login uses this email address, so a password link cannot be sent safely. Give this partner a different email first.');
        }
        if (! EmailConfigurationService::isEmailConfigured()) {
            throw new RuntimeException('Email is not set up yet (Settings > Global Config > Email), so the set-password link was not sent. Send it from the partner page once email is set up.');
        }

        try {
            EmailConfigurationService::configureEmailSettings();
            $token = Password::broker()->createToken($user);
            // Only a reset that follows a staff invitation confirms the email (see NewPasswordController).
            $user->forceFill(['portal_invited_at' => now()])->save();
            $firmName = (string) optional(Firm::find($partner->firm_id ?? $user->firm_id))->name;
            $user->notify(new PartnerAccessInvite($token, $firmName));
        } catch (\Throwable $e) {
            Log::error('Partner access invite failed: ' . $e->getMessage(), ['partner_id' => $partner->id]);
            throw new RuntimeException('The set-password email could not be sent. Check the email settings, then send it again from the partner page.');
        }
    }

    /** False for blank, invalid and generated name@partner placeholder addresses. */
    private function isRealEmail(string $email): bool
    {
        return $email !== ''
            && filter_var($email, FILTER_VALIDATE_EMAIL)
            && ! str_ends_with(mb_strtolower($email), '@partner');
    }
}
