<?php

use App\Models\BankAccount;
use App\Models\ClientAccountTransaction;
use App\Models\CourtCase;
use App\Models\Firm;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Services\DocumentSequence;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Office receipt numbers come from a per-firm counter taken under a row lock
 * (document_sequences), not from MAX(id) + 1. Sqlite ignores FOR UPDATE, so these
 * tests cover the numbering rules; the lock itself only acts on MySQL.
 */
beforeEach(function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-05 10:00'));
    $this->firm = Firm::create(['name' => 'Firm A', 'status' => 'active']);
    $this->other = Firm::create(['name' => 'Firm B', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = collect(['view-accounting', 'create-receipts', 'edit-receipts', 'delete-receipts'])->map(fn ($n) => Permission::findOrCreate($n));
    Role::findOrCreate('Akaun')->syncPermissions($perms);
    $this->user = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->user->assignRole('Akaun');

    $this->case = CourtCase::create(['case_number' => 'RN-1', 'title' => 'Receipt case', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);
    $this->invoice = TaxInvoice::create([
        'invoice_no' => 'INV-1', 'case_id' => $this->case->id, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31',
        'customer_name' => 'Client', 'customer_address' => 'KL', 'total' => 1000, 'status' => 'sent', 'firm_id' => $this->firm->id,
    ]);

    // A receipt saved the old way, with a number of its own choosing.
    $this->receipt = fn (string $no, int $firmId, array $extra = []) => Receipt::create(array_merge([
        'receipt_no' => $no, 'firm_id' => $firmId, 'receipt_date' => '2026-12-01',
        'payment_method' => 'cash', 'amount_paid' => 100, 'status' => 'confirmed',
    ], $extra));
    $this->as = fn () => $this->actingAs($this->user)->withSession(['current_firm_id' => $this->firm->id]);
});

test('numbering continues from the highest receipt number the firm already has', function () {
    ($this->receipt)('RCP-00007', $this->firm->id);
    ($this->receipt)('RCP-00041', $this->firm->id);
    ($this->receipt)('RCP-00012', $this->firm->id);

    expect(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-00042')
        ->and(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-00043');
});

test('each firm has its own sequence', function () {
    ($this->receipt)('RCP-00090', $this->other->id);

    expect(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-00001')
        ->and(Receipt::generateReceiptNumber($this->other->id))->toBe('RCP-00091')
        ->and(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-00002');
});

test('a number already taken is never handed out, even when the counter is behind', function () {
    // The old MAX(id) + 1 rule: three receipts with ids 1..3 but numbered up to 5
    // would have produced RCP-00004 again for the next one.
    ($this->receipt)('RCP-00003', $this->firm->id);
    ($this->receipt)('RCP-00004', $this->firm->id);
    ($this->receipt)('RCP-00005', $this->firm->id);
    DB::table('document_sequences')->insert(['firm_id' => $this->firm->id, 'name' => 'receipt', 'next_number' => 2]);

    expect(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-00006')
        ->and(DB::table('document_sequences')->where('firm_id', $this->firm->id)->value('next_number'))->toBe(7);
});

test('other number formats do not disturb the sequence', function () {
    ($this->receipt)('MANUAL-999', $this->firm->id);
    ($this->receipt)('RCP-00002', $this->firm->id);

    expect(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-00003');
});

test('numbers above 99999 keep counting', function () {
    ($this->receipt)('RCP-99999', $this->firm->id);

    expect(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-100000')
        ->and(Receipt::generateReceiptNumber($this->firm->id))->toBe('RCP-100001');
});

test('a receipt that fails to save does not use up its number', function () {
    try {
        DB::transaction(function () {
            Receipt::createWithNumber(['firm_id' => $this->firm->id, 'receipt_date' => '2026-12-01', 'payment_method' => 'cash', 'amount_paid' => 50, 'status' => 'confirmed']);
            throw new RuntimeException('save failed');
        });
    } catch (RuntimeException) {
    }

    $receipt = Receipt::createWithNumber(['firm_id' => $this->firm->id, 'receipt_date' => '2026-12-01', 'payment_method' => 'cash', 'amount_paid' => 50, 'status' => 'confirmed']);
    expect($receipt->receipt_no)->toBe('RCP-00001')
        ->and(Receipt::withoutGlobalScopes()->count())->toBe(1);
});

test('a firm made after the migration gets its counter on its first receipt', function () {
    $new = Firm::create(['name' => 'Firm C', 'status' => 'active']);
    DB::table('document_sequences')->where('firm_id', $new->id)->delete();

    expect(DocumentSequence::take($new->id, 'receipt'))->toBe(1)
        ->and(DocumentSequence::take($new->id, 'receipt'))->toBe(2)
        ->and(DB::table('document_sequences')->where('firm_id', $new->id)->count())->toBe(1);
});

test('the migration starts every firm after its highest existing receipt number', function () {
    ($this->receipt)('RCP-00012', $this->firm->id);
    ($this->receipt)('RCP-00003', $this->firm->id);
    DB::table('document_sequences')->delete();

    (include database_path('migrations/2026_12_05_000017_create_document_sequences.php'))->up();

    $next = DB::table('document_sequences')->where('name', 'receipt')->pluck('next_number', 'firm_id');
    expect((int) $next[$this->firm->id])->toBe(13)
        ->and((int) $next[$this->other->id])->toBe(1);
});

test('the database still refuses a duplicate number within a firm, but not across firms', function () {
    ($this->receipt)('RCP-00001', $this->firm->id);
    ($this->receipt)('RCP-00001', $this->other->id);

    expect(fn () => ($this->receipt)('RCP-00001', $this->firm->id))->toThrow(UniqueConstraintViolationException::class);
});

test('receipts from the receipt form and from client account transfers share one sequence', function () {
    ($this->receipt)('RCP-00004', $this->firm->id);
    BankAccount::create(['firm_id' => $this->firm->id, 'name' => 'Client Account', 'bank_name' => 'Maybank', 'account_number' => '5140-1', 'type' => 'client', 'is_active' => true]);

    ($this->as)()->post('/receipt', [
        'case_id' => '', 'quotation_id' => '', 'tax_invoice_id' => $this->invoice->id, 'receipt_date' => '2026-12-02', 'payment_method' => 'cash',
        'amount_paid' => '300', 'outstanding_balance' => '0',
    ])->assertRedirect()->assertSessionHasNoErrors();

    ($this->as)()->post("/client-account/case/{$this->case->id}", ['type' => 'deposit', 'txn_date' => '2026-12-02', 'amount' => '1000', 'description' => 'Deposit'])
        ->assertSessionHasNoErrors();
    ($this->as)()->post("/client-account/case/{$this->case->id}", [
        'type' => 'transfer_to_office', 'txn_date' => '2026-12-03', 'amount' => '700', 'description' => 'Fees',
        'tax_invoice_id' => $this->invoice->id, 'create_receipt' => '1',
    ])->assertSessionHasNoErrors();

    $numbers = Receipt::withoutGlobalScopes()->where('firm_id', $this->firm->id)->orderBy('id')->pluck('receipt_no')->all();
    expect($numbers)->toBe(['RCP-00004', 'RCP-00005', 'RCP-00006'])
        ->and($this->invoice->fresh()->status)->toBe('paid');
});

test('the invoice balance leaves out a cancelled receipt, whichever controller works it out', function () {
    BankAccount::create(['firm_id' => $this->firm->id, 'name' => 'Client Account', 'bank_name' => 'Maybank', 'account_number' => '5140-1', 'type' => 'client', 'is_active' => true]);
    ($this->as)()->post("/client-account/case/{$this->case->id}", ['type' => 'deposit', 'txn_date' => '2026-12-02', 'amount' => '1000', 'description' => 'Deposit']);
    ($this->as)()->post("/client-account/case/{$this->case->id}", [
        'type' => 'transfer_to_office', 'txn_date' => '2026-12-03', 'amount' => '600', 'description' => 'Fees',
        'tax_invoice_id' => $this->invoice->id, 'create_receipt' => '1',
    ]);
    $transfer = ClientAccountTransaction::withoutGlobalScopes()->where('type', 'transfer_to_office')->firstOrFail();
    expect($this->invoice->fresh()->status)->toBe('partially_paid');

    ($this->as)()->post("/client-account/case/{$this->case->id}/transactions/{$transfer->id}/void", ['void_reason' => 'Wrong amount'])
        ->assertSessionHasNoErrors();
    expect($this->invoice->fresh()->status)->toBe('sent');

    // A receipt from the form: the cancelled 600 no longer counts towards the invoice.
    ($this->as)()->post('/receipt', [
        'case_id' => '', 'quotation_id' => '', 'tax_invoice_id' => $this->invoice->id, 'receipt_date' => '2026-12-04', 'payment_method' => 'cash',
        'amount_paid' => '400', 'outstanding_balance' => '0',
    ])->assertSessionHasNoErrors();

    $receipt = Receipt::withoutGlobalScopes()->where('status', 'confirmed')->latest('id')->firstOrFail();
    expect($this->invoice->fresh()->status)->toBe('partially_paid')
        ->and((float) $receipt->outstanding_balance)->toBe(600.0)
        ->and($receipt->receipt_no)->toBe('RCP-00002');
});

test('deleting or moving a receipt puts the old invoice back to what it is owed', function () {
    $second = TaxInvoice::create([
        'invoice_no' => 'INV-2', 'case_id' => $this->case->id, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31',
        'customer_name' => 'Client', 'customer_address' => 'KL', 'total' => 500, 'status' => 'sent', 'firm_id' => $this->firm->id,
    ]);
    ($this->as)()->post('/receipt', [
        'case_id' => '', 'quotation_id' => '', 'tax_invoice_id' => $this->invoice->id, 'receipt_date' => '2026-12-02', 'payment_method' => 'cash',
        'amount_paid' => '1000', 'outstanding_balance' => '0',
    ]);
    $receipt = Receipt::withoutGlobalScopes()->firstOrFail();
    expect($this->invoice->fresh()->status)->toBe('paid');

    ($this->as)()->put("/receipt/{$receipt->id}", [
        'tax_invoice_id' => $second->id, 'receipt_date' => '2026-12-02', 'payment_method' => 'cash',
        'amount_paid' => '500', 'outstanding_balance' => '0', 'case_id' => null, 'quotation_id' => null,
    ])->assertSessionHasNoErrors();
    expect($this->invoice->fresh()->status)->toBe('sent')
        ->and($second->fresh()->status)->toBe('paid');

    ($this->as)()->deleteJson("/receipt/{$receipt->id}")->assertOk();
    expect($second->fresh()->status)->toBe('sent');
});
