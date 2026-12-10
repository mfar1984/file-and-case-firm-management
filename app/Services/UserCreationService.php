<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class UserCreationService
{

    /**
     * Create a user account for a partner.
     *
     * The account gets a random password that is never shown or sent: the partner
     * sets their own password from the emailed link (see PartnerAccess::sendInvite).
     */
    public static function createUserForPartner($partnerData)
    {
        // Generate username from firm name using @partner format
        $username = self::generatePartnerUsername($partnerData['firm_name']);

        // Generate professional email format for username
        $generatedEmail = self::generatePartnerEmail($partnerData['firm_name']);

        // Use actual partner email if provided, otherwise use generated email
        $email = !empty($partnerData['incharge_email']) ? $partnerData['incharge_email'] : $generatedEmail;

        // Get firm context for user creation
        $currentUser = auth()->user();
        $firmId = null;
        if ($currentUser) {
            // For Super Admin, use session firm_id if available
            if ($currentUser->hasRole('Super Administrator') && session('current_firm_id')) {
                $firmId = session('current_firm_id');
            } else {
                // For regular users, use their assigned firm
                $firmId = $currentUser->firm_id;
            }
        } else {
            // Default to firm 1 if no user context
            $firmId = 1;
        }

        // Create user
        $user = User::create([
            'name' => $partnerData['incharge_name'],
            'username' => $username,
            'email' => $email,
            'phone' => $partnerData['incharge_contact'] ?? null,
            // Random and never shown: the partner sets a real password from the invitation.
            'password' => Hash::make(Str::random(64)),
            'department' => 'Partner',
            'notes' => 'Auto-generated user account for partner firm: ' . $partnerData['firm_name'],
            'firm_id' => $firmId,
        ]);

        // Assign partner role
        $user->assignRole(\App\Support\Roles::EXTERNAL_PARTNER);

        return [
            'user' => $user,
            'username' => $username,
        ];
    }

    /**
     * Generate unique username for partners using @partner format
     */
    private static function generatePartnerUsername($firmName)
    {
        $baseUsername = Str::slug($firmName, '') . '@partner';
        $username = $baseUsername;
        $counter = 1;

        while (User::where('username', $username)->exists()) {
            $username = Str::slug($firmName, '') . $counter . '@partner';
            $counter++;
        }

        return $username;
    }

    /** Unique username for a client portal login (name@client). */
    public static function clientUsername(string $clientName): string
    {
        return self::generateClientUsername(Str::slug($clientName, '') !== '' ? $clientName : 'client');
    }

    /**
     * Generate unique username for clients using @client format
     */
    private static function generateClientUsername($clientName)
    {
        $baseUsername = Str::slug($clientName, '') . '@client';
        $username = $baseUsername;
        $counter = 1;

        while (User::where('username', $username)->exists()) {
            $username = Str::slug($clientName, '') . $counter . '@client';
            $counter++;
        }

        return $username;
    }

    /**
     * Generate unique username (legacy method - kept for backward compatibility)
     */
    private static function generateUsername($name, $type)
    {
        $baseUsername = Str::slug($name, '') . '_' . $type;
        $username = $baseUsername;
        $counter = 1;

        while (User::where('username', $username)->exists()) {
            $username = $baseUsername . '_' . $counter;
            $counter++;
        }

        return $username;
    }


    /**
     * Generate a professional email format for partners.
     * This method takes the firm name and attempts to create a more readable email.
     * If the firm name is too short, it appends a unique ID.
     */
    private static function generatePartnerEmail($firmName)
    {
        $firmName = Str::slug($firmName, '');
        $email = $firmName;

        // If the firm name is very short (less than 5 characters), append a unique ID
        if (strlen($firmName) < 5) {
            $email .= '_' . Str::random(4);
        }

        // Ensure uniqueness
        $counter = 1;
        while (User::where('username', $email . '@partner')->exists()) {
            $email = $firmName . '_' . $counter;
            $counter++;
        }

        return $email . '@partner';
    }

} 