<?php

namespace App\Services;

use App\Models\EmailSetting;
use Illuminate\Support\Facades\Config;

class EmailConfigurationService
{
    /**
     * Configure email settings from database
     */
    public static function configureEmailSettings()
    {
        $emailSettings = EmailSetting::getEmailSettings();

        // Configure mail settings
        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp.transport', 'smtp');
        Config::set('mail.mailers.smtp.host', $emailSettings->smtp_host);
        Config::set('mail.mailers.smtp.port', $emailSettings->smtp_port);
        Config::set('mail.mailers.smtp.username', $emailSettings->email_username);
        Config::set('mail.mailers.smtp.password', $emailSettings->email_password);
        Config::set('mail.mailers.smtp.encryption', $emailSettings->encryption ? 'tls' : null);
        Config::set('mail.mailers.smtp.timeout', null);
        Config::set('mail.mailers.smtp.local_domain', env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)));

        // Configure from address
        Config::set('mail.from.address', $emailSettings->from_email);
        Config::set('mail.from.name', $emailSettings->from_name);

        return $emailSettings;
    }

    /**
     * Get email settings for use in mail classes
     */
    public static function getEmailSettings()
    {
        return EmailSetting::getEmailSettings();
    }

    /**
     * Check if email is properly configured
     */
    public static function isEmailConfigured()
    {
        $settings = self::getEmailSettings();
        
        return !empty($settings->smtp_host) && 
               !empty($settings->smtp_port) && 
               !empty($settings->email_username) && 
               !empty($settings->email_password) &&
               !empty($settings->from_email);
    }

    /**
     * Point the SMTP mailer at one firm's settings, for code that runs
     * without a logged-in user (scheduled commands). Returns null when the
     * firm has no usable email settings.
     */
    public static function configureForFirm(int $firmId): ?EmailSetting
    {
        $settings = EmailSetting::withoutGlobalScope(\App\Scopes\FirmScope::class)->where('firm_id', $firmId)->first();
        if (! $settings || empty($settings->smtp_host) || empty($settings->smtp_port) || empty($settings->from_email)) {
            return null;
        }

        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp.transport', 'smtp');
        Config::set('mail.mailers.smtp.host', $settings->smtp_host);
        Config::set('mail.mailers.smtp.port', $settings->smtp_port);
        Config::set('mail.mailers.smtp.username', $settings->email_username);
        Config::set('mail.mailers.smtp.password', $settings->email_password);
        Config::set('mail.mailers.smtp.encryption', $settings->encryption ? 'tls' : null);
        Config::set('mail.mailers.smtp.local_domain', env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)));
        Config::set('mail.from.address', $settings->from_email);
        Config::set('mail.from.name', $settings->from_name);
        \Illuminate\Support\Facades\Mail::purge('smtp');

        return $settings;
    }
}
