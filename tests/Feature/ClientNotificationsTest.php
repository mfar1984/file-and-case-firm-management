<?php

use App\Models\CaseFile;
use App\Models\CaseParty;
use App\Models\CaseStatus;
use App\Models\CaseType;
use App\Models\Client;
use App\Models\CourtCase;
use App\Models\EmailSetting;
use App\Models\Firm;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Notifications\ClientCaseUpdate;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Emails to a case's own clients, each behind its switch in Settings > Global Config > Email. */
beforeEach(function () {
    Notification::fake();
    $this->firm = Firm::create(['name' => 'Saleh & Co', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = collect(['view-cases', 'create-cases', 'edit-cases', 'view-files', 'upload-files', 'share-files', 'edit-invoices', 'create-invoices', 'view-invoices', 'view-dashboard'])
        ->map(fn ($n) => Permission::findOrCreate($n));
    Role::findOrCreate('Pengurusan / Rakan Kongsi')->syncPermissions($perms);
    $this->staff = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->staff->assignRole('Pengurusan / Rakan Kongsi');
    $this->actingAs($this->staff)->withSession(['current_firm_id' => $this->firm->id]);

    $this->settings = EmailSetting::create(['smtp_host' => 'smtp.test', 'smtp_port' => 587, 'email_username' => 'apikey', 'email_password' => 'x',
        'from_name' => 'Saleh & Co', 'from_email' => 'noreply@saleh.test', 'firm_id' => $this->firm->id]);
    $this->type = CaseType::create(['code' => 'CA', 'description' => 'Civil Action', 'status' => 'active', 'firm_id' => $this->firm->id]);
    $this->active = CaseStatus::create(['name' => 'Active', 'description' => 'Active', 'color' => 'blue', 'status' => 'active', 'firm_id' => $this->firm->id]);
    $this->hearing = CaseStatus::create(['name' => 'Hearing', 'description' => 'Hearing', 'color' => 'yellow', 'status' => 'active', 'firm_id' => $this->firm->id]);
    $this->closed = CaseStatus::create(['name' => 'Closed', 'description' => 'Closed', 'color' => 'gray', 'status' => 'active', 'firm_id' => $this->firm->id]);

    $client = fn (string $name, ?string $email, array $extra = []) => Client::create(array_merge([
        'name' => $name, 'ic_passport' => (string) random_int(100000000000, 999999999999), 'phone' => '0123456789',
        'email' => $email, 'firm_id' => $this->firm->id,
    ], $extra));
    $this->ours = $client('Aminah', 'aminah@example.com');
    $this->noEmail = $client('Ali', 'ali@client'); // generated placeholder, not a real address
    $this->banned = $client('Banned Bhd', 'banned@example.com');
    $this->banned->forceFill(['is_banned' => true])->save();
    $this->opponent = $client('Opponent Sdn Bhd', 'opponent@example.com'); // a client of ours in another matter

    $this->case = CourtCase::create(['case_number' => 'CA-7', 'title' => 'Claim', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id,
        'client_side' => 'applicant', 'case_type_id' => $this->type->id, 'case_status_id' => $this->active->id]);
    foreach ([[$this->ours, 'plaintiff'], [$this->noEmail, 'plaintiff'], [$this->banned, 'plaintiff'], [$this->opponent, 'defendant']] as [$c, $side]) {
        CaseParty::create(['case_id' => $this->case->id, 'client_id' => $c->id, 'party_type' => $side, 'name' => $c->name, 'firm_id' => $this->firm->id]);
    }
    $this->on = fn (string ...$switches) => $this->settings->update(array_fill_keys($switches, true));
});

function sentTo(): array
{
    $to = [];
    Notification::assertSentOnDemand(ClientCaseUpdate::class, function ($n, $channels, AnonymousNotifiable $who) use (&$to) {
        $to[] = array_key_first($who->routes['mail']);

        return true;
    });

    return $to;
}

test('nothing is sent while the switch is off (the default)', function () {
    $this->case->update(['case_status_id' => $this->hearing->id]);
    Notification::assertNothingSent();
});

test('a status change emails only our own clients with a real address, and is logged on the case', function () {
    ($this->on)('notify_client_case_status');
    $this->case->update(['case_status_id' => $this->hearing->id]);

    expect(sentTo())->toBe(['aminah@example.com']);
    Notification::assertSentOnDemand(ClientCaseUpdate::class, fn ($n) => str_contains(implode(' ', $n->lines), 'is now: **Hearing**')
        && ! str_contains(implode(' ', $n->lines), 'Claim'));
    $log = \Spatie\Activitylog\Models\Activity::where('subject_type', CourtCase::class)->where('subject_id', $this->case->id)->latest('id')->first();
    expect($log->description)->toBe('Client emailed: Update on your case')->and($log->properties['sent_to'])->toBe(['aminah@example.com']);
});

test('closing the case says it was closed; saving without a status change sends nothing', function () {
    ($this->on)('notify_client_case_status');
    $this->case->update(['title' => 'Claim (amended)']);
    Notification::assertNothingSent();

    $this->case->update(['case_status_id' => $this->closed->id]);
    Notification::assertSentOnDemand(ClientCaseUpdate::class, fn ($n) => str_contains($n->lines[0], 'has been closed'));
});

test('a change that is rolled back sends nothing', function () {
    ($this->on)('notify_client_case_status');
    try {
        DB::transaction(function () {
            $this->case->update(['case_status_id' => $this->hearing->id]);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    Notification::assertNothingSent();
});

test('opening a case emails the client the case reference', function () {
    ($this->on)('notify_client_case_opened');
    $this->post('/case', [
        'case_ref' => 'CA-8', 'person_in_charge' => 'PIC', 'case_type_id' => $this->type->id, 'case_status_id' => $this->active->id,
        'client_side' => 'applicant', 'generate_wta' => '0',
        'plaintiffs' => [['name' => 'Aminah', 'client_id' => $this->ours->id, 'role' => 'Plaintiff']],
        'defendants' => [['name' => 'Debtor Bhd', 'role' => 'Defendant']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $number = CourtCase::where('firm_id', $this->firm->id)->latest('id')->value('case_number');
    expect(sentTo())->toBe(['aminah@example.com']);
    Notification::assertSentOnDemand(ClientCaseUpdate::class, fn ($n) => $n->event === 'case_opened' && str_contains($n->lines[0], $number));
});

test('sharing a document emails only clients who can see it in the portal', function () {
    ($this->on)('notify_client_documents');
    $file = CaseFile::create(['case_ref' => 'CA-7', 'file_name' => 'Writ.pdf', 'file_path' => 'case-files/w.pdf', 'file_size' => 10, 'mime_type' => 'application/pdf', 'status' => 'IN', 'firm_id' => $this->firm->id]);

    $this->patch("/file-management/{$file->id}/share", ['shared_with_client' => 1]);
    Notification::assertNothingSent(); // Aminah has no portal login yet

    $this->ours->update(['user_id' => User::factory()->create(['firm_id' => $this->firm->id, 'email' => 'aminah@example.com'])->id]);
    $this->patch("/file-management/{$file->id}/share", ['shared_with_client' => 0]);
    $this->patch("/file-management/{$file->id}/share", ['shared_with_client' => 1]);
    expect(sentTo())->toBe(['aminah@example.com']);
    Notification::assertSentOnDemand(ClientCaseUpdate::class, fn ($n) => $n->portalUrl === route('login') && ! str_contains(implode(' ', $n->lines), 'Writ'));
});

test('marking a tax invoice as sent emails its customer', function () {
    ($this->on)('notify_client_invoices');
    $invoice = TaxInvoice::create(['invoice_no' => 'INV-0001', 'case_id' => $this->case->id, 'customer_name' => 'Aminah', 'customer_email' => 'billing@aminah.example',
        'customer_address' => 'KL', 'invoice_date' => now(), 'due_date' => now()->addDays(30), 'subtotal' => 500, 'total' => 500, 'status' => 'draft', 'firm_id' => $this->firm->id]);

    $this->patchJson("/tax-invoice/{$invoice->id}/send")->assertOk();
    expect(sentTo())->toBe(['billing@aminah.example']);
    Notification::assertSentOnDemand(ClientCaseUpdate::class, fn ($n) => str_contains(implode(' ', $n->lines), 'RM 500.00'));
});

test('the email settings page saves the client switches', function () {
    Permission::findOrCreate('manage-email-settings');
    Role::findOrCreate('Pengurusan / Rakan Kongsi')->givePermissionTo('manage-email-settings');
    $this->postJson('/settings/email', ['smtp_host' => 'smtp.test', 'notify_client_case_status' => true, 'notify_client_documents' => false])->assertOk();
    expect($this->settings->fresh()->notify_client_case_status)->toBeTrue()->and($this->settings->fresh()->notify_client_documents)->toBeFalse();
    expect($this->getJson('/settings/email/get')->json('notify_client_case_status'))->toBeTrue();
});

test('an invoice with no customer email goes only to the case client it names', function () {
    ($this->on)('notify_client_invoices');
    $other = Client::create(['name' => 'Siti', 'ic_passport' => '900101015555', 'phone' => '011', 'email' => 'siti@example.com', 'firm_id' => $this->firm->id]);
    CaseParty::create(['case_id' => $this->case->id, 'client_id' => $other->id, 'party_type' => 'plaintiff', 'name' => 'Siti', 'firm_id' => $this->firm->id]);
    $invoice = TaxInvoice::create(['invoice_no' => 'INV-0002', 'case_id' => $this->case->id, 'customer_name' => 'Aminah', 'customer_email' => null,
        'customer_address' => 'KL', 'invoice_date' => now(), 'due_date' => now()->addDays(30), 'subtotal' => 100, 'total' => 100, 'status' => 'draft', 'firm_id' => $this->firm->id]);

    $this->patchJson("/tax-invoice/{$invoice->id}/send")->assertOk();
    expect(sentTo())->toBe(['aminah@example.com']);
});

test('an invoice cannot be tied to another firm\'s case, and such a link emails nobody', function () {
    ($this->on)('notify_client_invoices');
    $firmB = Firm::create(['name' => 'Firm B', 'status' => 'active']);
    $caseB = CourtCase::withoutGlobalScopes()->create(['case_number' => 'B-1', 'title' => 'B', 'person_in_charge' => 'X', 'firm_id' => $firmB->id,
        'client_side' => 'applicant', 'case_type_id' => $this->type->id, 'case_status_id' => $this->active->id]);

    $this->post('/tax-invoice', ['case_id' => $caseB->id])->assertSessionHasErrors('case_id');

    $theirs = Client::withoutGlobalScopes()->create(['name' => 'Aminah', 'ic_passport' => '800101015555', 'phone' => '011', 'email' => 'aminah@firmb.example', 'firm_id' => $firmB->id]);
    CaseParty::withoutGlobalScopes()->create(['case_id' => $caseB->id, 'client_id' => $theirs->id, 'party_type' => 'plaintiff', 'name' => 'Aminah', 'firm_id' => $firmB->id]);

    $invoice = TaxInvoice::create(['invoice_no' => 'INV-0003', 'case_id' => $caseB->id, 'customer_name' => 'Aminah', 'customer_email' => null,
        'customer_address' => 'KL', 'invoice_date' => now(), 'due_date' => now()->addDays(30), 'subtotal' => 100, 'total' => 100, 'status' => 'draft', 'firm_id' => $this->firm->id]);
    app(\App\Services\ClientNotifier::class)->invoiceIssued($invoice);
    Notification::assertNothingSent(); // not firm B's client

    $invoice->update(['customer_email' => 'billing@aminah.example']);
    app(\App\Services\ClientNotifier::class)->invoiceIssued($invoice);
    Notification::assertSentOnDemand(ClientCaseUpdate::class, fn ($n) => ! str_contains(implode(' ', $n->lines), 'B-1')); // firm B's case number stays out
});

test('a case with no side recorded only emails plaintiff-side clients', function () {
    ($this->on)('notify_client_case_status');
    $this->case->forceFill(['client_side' => null])->saveQuietly();
    $this->case->update(['case_status_id' => $this->hearing->id]);
    expect(sentTo())->toBe(['aminah@example.com']); // not the opponent on the defendant side
});

test('a mail error never breaks or undoes the change', function () {
    ($this->on)('notify_client_case_status');
    Notification::shouldReceive('route')->andThrow(new RuntimeException('smtp down'));
    $this->postJson("/case/{$this->case->id}/change-status", ['status_id' => $this->hearing->id])->assertOk()->assertJson(['success' => true]);
    expect($this->case->fresh()->case_status_id)->toBe($this->hearing->id);
});

test('a case cannot be given another firm\'s status', function () {
    $firmB = Firm::create(['name' => 'Firm B', 'status' => 'active']);
    $foreign = CaseStatus::withoutGlobalScopes()->create(['name' => 'Secret', 'description' => 'x', 'color' => 'red', 'status' => 'active', 'firm_id' => $firmB->id]);
    $this->postJson("/case/{$this->case->id}/change-status", ['status_id' => $foreign->id])->assertStatus(422);
    expect($this->case->fresh()->case_status_id)->toBe($this->active->id);
});

test('an unexpected error while preparing the email is logged, not thrown at the save', function () {
    ($this->on)('notify_client_case_status');
    \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
    \Illuminate\Support\Facades\Schema::drop('clients'); // makes the recipient lookup fail after commit
    \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

    DB::transaction(fn () => $this->case->update(['case_status_id' => $this->hearing->id]));
    expect(CourtCase::withoutGlobalScopes()->find($this->case->id)->case_status_id)->toBe($this->hearing->id);
    Notification::assertNothingSent();
});
