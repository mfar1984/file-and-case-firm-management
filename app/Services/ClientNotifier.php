<?php

namespace App\Services;

use App\Models\CaseParty;
use App\Models\CaseStatus;
use App\Models\Client;
use App\Models\CourtCase;
use App\Models\EmailSetting;
use App\Models\Firm;
use App\Models\TaxInvoice;
use App\Notifications\ClientCaseUpdate;
use App\Scopes\FirmScope;
use App\Support\LegalConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * Emails a case's own clients when something happens on the case. Each kind of
 * email has a switch in Settings > Global Config > Email, off until the firm turns
 * it on. Sending runs after the database change is committed, and a mail failure
 * is logged but never undoes or blocks the change itself.
 */
class ClientNotifier
{
    public const SWITCHES = [
        'case_opened' => 'notify_client_case_opened',
        'case_status' => 'notify_client_case_status',
        'documents' => 'notify_client_documents',
        'invoice' => 'notify_client_invoices',
    ];

    public function caseOpened(CourtCase $case): void
    {
        $this->forCase($case, 'case_opened', 'Your case file has been opened', fn () => [
            "We have opened a case file for you. Your case reference is **{$case->case_number}**.",
            'Please quote this reference whenever you contact us about the case.',
        ]);
    }

    public function caseStatusChanged(CourtCase $case): void
    {
        $this->forCase($case, 'case_status', 'Update on your case', function () use ($case) {
            $status = CaseStatus::withoutGlobalScope(FirmScope::class)->where('firm_id', $case->firm_id)->find($case->case_status_id);
            if (! $status) {
                return null;
            }

            return LegalConfig::isClosedStatusName($status->name)
                ? ["Your case **{$case->case_number}** has been closed.", 'Thank you for choosing us.']
                : ["The status of your case **{$case->case_number}** is now: **{$status->name}**."];
        });
    }

    public function documentsShared(CourtCase $case, int $count): void
    {
        if ($count < 1) {
            return;
        }
        $this->forCase($case, 'documents', 'New document for your case', fn () => [
            ($count === 1 ? 'A new document has' : "{$count} new documents have") . " been shared with you for case **{$case->case_number}**.",
        ], portalOnly: true);
    }

    public function invoiceIssued(TaxInvoice $invoice): void
    {
        $case = $invoice->case_id
            ? CourtCase::withoutGlobalScopes()->where('firm_id', $invoice->firm_id)->find($invoice->case_id)
            : null;
        $lines = fn () => array_values(array_filter([
            "Tax invoice **{$invoice->invoice_no}** has been issued to you.",
            'Amount: **RM ' . number_format((float) $invoice->total, 2) . '**' . ($invoice->due_date ? ', due on ' . $invoice->due_date->format('d/m/Y') . '.' : '.'),
            $case ? "Case reference: {$case->case_number}." : null,
            'Please contact us if you need a copy of the invoice.',
        ]));

        // The invoice's own customer email first; otherwise the case's client it is addressed to.
        $email = trim((string) $invoice->customer_email);
        if ($this->usable($email)) {
            $this->send((int) $invoice->firm_id, 'invoice', 'Tax invoice ' . $invoice->invoice_no, collect([[
                'email' => $email, 'name' => $invoice->customer_name ?: 'Customer', 'portal' => null,
            ]]), $lines, $case ?? $invoice);

            return;
        }
        // Only the client named on the invoice, never every client of the case.
        $name = mb_strtolower(trim((string) $invoice->customer_name));
        if ($case && $name !== '') {
            $this->send((int) $invoice->firm_id, 'invoice', 'Tax invoice ' . $invoice->invoice_no,
                fn () => $this->recipients($case)->filter(fn ($r) => mb_strtolower(trim($r['name'])) === $name)->values(),
                $lines, $invoice);
        }
    }

    /** The clients named on our side of the case who can receive email. */
    public function recipients(CourtCase $case, bool $portalOnly = false): Collection
    {
        // A case with no side recorded counts as plaintiff/applicant, as everywhere else in the app.
        $clientIds = CaseParty::withoutGlobalScopes()->where('case_id', $case->id)->whereNotNull('client_id')
            ->whereIn('party_type', $case->ourPartyTypes())
            ->pluck('client_id')->unique();

        return Client::withoutGlobalScopes()->with('user')->whereIn('id', $clientIds)
            ->where('firm_id', $case->firm_id)->where(fn ($q) => $q->whereNull('is_banned')->orWhere('is_banned', false))
            ->get()
            ->map(function (Client $client) use ($portalOnly) {
                $portal = $client->user && $client->user->is_active !== false ? route('login') : null;
                if ($portalOnly && ! $portal) {
                    return null; // Shared documents can only be seen in the portal.
                }

                return ['email' => trim((string) $client->email), 'name' => $client->name, 'portal' => $portal];
            })
            ->filter(fn ($r) => $r && $this->usable($r['email']))
            ->unique(fn ($r) => mb_strtolower($r['email']))
            ->values();
    }

    /** @param  \Illuminate\Database\Eloquent\Model|null  $loggedOn  the record the activity log entry goes on (the case by default) */
    private function forCase(CourtCase $case, string $event, string $subject, callable $lines, bool $portalOnly = false, $loggedOn = null): void
    {
        $this->send((int) $case->firm_id, $event, $subject, fn () => $this->recipients($case, $portalOnly), $lines, $loggedOn ?? $case);
    }

    /**
     * @param  Collection|callable  $recipients
     * @param  callable  $lines  returns the message lines, or null to send nothing
     */
    private function send(int $firmId, string $event, string $subject, $recipients, callable $lines, $loggedOn): void
    {
        try {
            $settings = EmailSetting::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId)->first();
            if (! $settings || ! $settings->{self::SWITCHES[$event]}) {
                return;
            }
            $causer = auth()->user();
        } catch (\Throwable $e) {
            Log::error('Client email skipped: ' . $e->getMessage(), ['firm_id' => $firmId, 'event' => $event]);

            return;
        }

        // After the surrounding transaction commits (straight away when there is none).
        // Nothing here may throw: the change being reported is already saved.
        DB::afterCommit(function () use ($firmId, $event, $subject, $recipients, $lines, $loggedOn, $causer) {
            try {
                $this->deliver($firmId, $event, $subject, $recipients, $lines, $loggedOn, $causer);
            } catch (\Throwable $e) {
                Log::error('Client email failed: ' . $e->getMessage(), ['firm_id' => $firmId, 'event' => $event]);
            }
        });
    }

    private function deliver(int $firmId, string $event, string $subject, $recipients, callable $lines, $loggedOn, $causer): void
    {
        $recipients = is_callable($recipients) ? $recipients() : $recipients;
        $body = $lines();
        if ($recipients->isEmpty() || ! $body) {
            return;
        }
        if (! EmailConfigurationService::configureForFirm($firmId)) {
            Log::warning('Client email not sent: email is not set up for the firm.', ['firm_id' => $firmId, 'event' => $event]);

            return;
        }
        Config::set('mail.mailers.smtp.timeout', 15);
        Mail::purge('smtp');
        $firmName = (string) (Firm::find($firmId)?->name ?: config('app.name'));

        $sent = [];
        $failed = [];
        $serverDown = false;
        foreach ($recipients as $r) {
            if ($serverDown) {
                $failed[] = $r['email']; // the mail server can't be reached: don't wait on it again

                continue;
            }
            try {
                Notification::route('mail', [$r['email'] => $r['name']])
                    ->notifyNow(new ClientCaseUpdate($event, $subject, $r['name'], $firmName, $body, $r['portal']));
                $sent[] = $r['email'];
            } catch (\Throwable $e) {
                $failed[] = $r['email'];
                $serverDown = $e instanceof \Symfony\Component\Mailer\Exception\TransportExceptionInterface;
                Log::error('Client email failed: ' . $e->getMessage(), ['firm_id' => $firmId, 'event' => $event, 'to' => $r['email']]);
            }
        }

        activity()->performedOn($loggedOn)->causedBy($causer)
            ->withProperties(['event' => $event, 'sent_to' => $sent, 'failed' => $failed])
            ->log($failed && ! $sent ? 'Client email failed: ' . $subject : 'Client emailed: ' . $subject);
    }

    /** A real address. PHP's check also rejects generated placeholders such as "name@client" (no dotted domain). */
    private function usable(string $email): bool
    {
        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
