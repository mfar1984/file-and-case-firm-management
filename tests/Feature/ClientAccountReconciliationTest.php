<?php

use App\Models\BankAccount;
use App\Models\ClientAccountReconciliation;
use App\Models\ClientAccountTransaction;
use App\Models\CourtCase;
use App\Models\Firm;
use App\Models\User;
use App\Services\ClientAccountReconciliationService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Monthly client account reconciliation, sign-off and the lock on signed-off months. */
beforeEach(function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-05 10:00'));
    $this->firm = Firm::create(['name' => 'Test Firm', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = fn (array $names) => collect($names)->map(fn ($n) => Permission::findOrCreate($n));
    $base = ['view-accounting', 'create-receipts', 'delete-receipts', 'reconcile-client-account'];
    Role::findOrCreate('Administrator')->syncPermissions($perms([...$base, 'approve-reconciliation']));
    Role::findOrCreate('Akaun')->syncPermissions($perms($base));
    Role::findOrCreate('Kerani')->syncPermissions($perms(['view-accounting']));

    $this->partner = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->partner->assignRole('Administrator');
    $this->accounts = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->accounts->assignRole('Akaun');
    $this->clerk = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->clerk->assignRole('Kerani');

    $this->bank = BankAccount::create(['firm_id' => $this->firm->id, 'name' => 'Client Account', 'bank_name' => 'Maybank', 'account_number' => '5140-1111', 'type' => 'client', 'is_active' => true]);
    $this->case = CourtCase::create(['case_number' => 'CA-1', 'title' => 'Ledger case', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);

    $this->txn = fn (string $type, float $amount, string $date, array $extra = []) => ClientAccountTransaction::create(array_merge([
        'firm_id' => $this->firm->id, 'case_id' => $this->case->id, 'bank_account_id' => $this->bank->id,
        'txn_date' => $date, 'type' => $type, 'amount' => $amount, 'description' => "$type $amount",
    ], $extra));

    // November: a deposit on the statement, a payment and a deposit not yet on it. Cash book 900.
    $this->d1 = ($this->txn)('deposit', 1000, '2026-11-03', ['cleared_date' => '2026-11-04']);
    $this->p1 = ($this->txn)('payment_out', 300, '2026-11-20');
    $this->d2 = ($this->txn)('deposit', 200, '2026-11-30');

    $this->as = function (User $user) {
        return $this->actingAs($user)->withSession(['current_firm_id' => $this->firm->id]);
    };
    $this->rec = fn (float $statement, string $period = '2026-11-30', string $status = 'draft') => ClientAccountReconciliation::create([
        'firm_id' => $this->firm->id, 'bank_account_id' => $this->bank->id, 'period_end' => $period,
        'statement_balance' => $statement, 'status' => $status, 'prepared_by' => $this->accounts->id,
    ]);
});

test('the figures agree when the statement balance is explained by uncleared entries', function () {
    $f = app(ClientAccountReconciliationService::class)->figures(($this->rec)(1000));

    expect($f['cash_book'])->toBe(900.0)
        ->and($f['uncleared_deposits_total'])->toBe(200.0)
        ->and($f['unpresented_payments_total'])->toBe(300.0)
        ->and($f['adjusted_bank'])->toBe(900.0)
        ->and($f['bank_difference'])->toBe(0.0)
        ->and($f['ledger_total'])->toBe(900.0)
        ->and($f['ledger_difference'])->toBe(0.0)
        ->and($f['uncleared_deposits']->pluck('id')->all())->toBe([$this->d2->id])
        ->and($f['unpresented_payments']->pluck('id')->all())->toBe([$this->p1->id]);
});

test('an entry cleared after the month end still counts as uncleared for that month', function () {
    $this->p1->update(['cleared_date' => '2026-12-02']);
    $f = app(ClientAccountReconciliationService::class)->figures(($this->rec)(1000));

    expect($f['unpresented_payments']->pluck('id')->all())->toBe([$this->p1->id])
        ->and($f['bank_difference'])->toBe(0.0);
});

test('accounts staff start a reconciliation and tick what is on the statement', function () {
    ($this->as)($this->accounts)->post('/client-account/reconciliations', [
        'bank_account_id' => $this->bank->id, 'month' => '2026-11', 'statement_balance' => '700',
    ])->assertRedirect();
    $rec = ClientAccountReconciliation::firstOrFail();
    expect($rec->period_end->toDateString())->toBe('2026-11-30')->and($rec->status)->toBe('draft');

    ($this->as)($this->accounts)->put("/client-account/reconciliations/{$rec->id}", [
        'statement_balance' => '700', 'row_count' => 3,
        'rows' => [$this->d1->id => '2026-11-04', $this->p1->id => '2026-11-25', $this->d2->id => ''],
    ])->assertSessionHasNoErrors();

    expect($this->p1->fresh()->cleared_date->toDateString())->toBe('2026-11-25')
        ->and($this->p1->fresh()->cleared_by)->toBe($this->accounts->id)
        ->and($this->d2->fresh()->cleared_date)->toBeNull();

    // Ticked entries stay on the checklist, ticked, with their date.
    $html = ($this->as)($this->accounts)->get("/client-account/reconciliations/{$rec->id}")->assertOk()->getContent();
    expect($html)->toContain('name="row_count" value="3"')
        ->and($html)->toMatch('/name="rows\['.$this->p1->id.'\]" x-show="on"[^>]*value="2026-11-25"/');

    $f = app(ClientAccountReconciliationService::class)->figures($rec->fresh());
    expect($f['bank_difference'])->toBe(0.0);

    // Unticking clears it again; a statement date before the entry is refused.
    ($this->as)($this->accounts)->put("/client-account/reconciliations/{$rec->id}", [
        'statement_balance' => '700', 'row_count' => 2, 'rows' => [$this->p1->id => '', $this->d2->id => '2026-11-01'],
    ])->assertSessionHasErrors('cleared');
    expect($this->p1->fresh()->cleared_date)->toBeNull()->and($this->d2->fresh()->cleared_date)->toBeNull();
});

test('a partner signs off a balanced month and its entries are then locked', function () {
    $rec = ($this->rec)(1000);
    ($this->as)($this->accounts)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertForbidden();

    ($this->as)($this->partner)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertSessionHasNoErrors();
    $rec->refresh();
    expect($rec->status)->toBe('signed_off')
        ->and($rec->signed_off_by)->toBe($this->partner->id)
        ->and((float) $rec->cash_book_balance)->toBe(900.0)
        ->and((float) $rec->ledger_total)->toBe(900.0)
        ->and((float) $rec->unpresented_payments)->toBe(300.0);

    // New entry in the locked month: refused. In December: allowed.
    ($this->as)($this->accounts)->post("/client-account/case/{$this->case->id}", [
        'type' => 'deposit', 'txn_date' => '2026-11-15', 'amount' => 50, 'description' => 'Late entry',
    ])->assertSessionHasErrors('txn_date');
    ($this->as)($this->accounts)->post("/client-account/case/{$this->case->id}", [
        'type' => 'deposit', 'txn_date' => '2026-12-01', 'amount' => 50, 'description' => 'December entry',
    ])->assertSessionHasNoErrors();
    expect(ClientAccountTransaction::where('description', 'December entry')->value('bank_account_id'))->toBe($this->bank->id)
        ->and(ClientAccountTransaction::where('description', 'Late entry')->exists())->toBeFalse();

    // Voiding a locked entry: refused.
    ($this->as)($this->accounts)->post("/client-account/case/{$this->case->id}/transactions/{$this->p1->id}/void", ['void_reason' => 'Mistake'])
        ->assertSessionHasErrors('void_reason');
    expect($this->p1->fresh()->voided_at)->toBeNull();

    // The month cannot be started again, and the signed-off reconciliation cannot be edited or deleted.
    ($this->as)($this->accounts)->post('/client-account/reconciliations', ['bank_account_id' => $this->bank->id, 'month' => '2026-11', 'statement_balance' => 1])
        ->assertSessionHasErrors('month');
    ($this->as)($this->accounts)->put("/client-account/reconciliations/{$rec->id}", ['statement_balance' => 1])->assertForbidden();
    ($this->as)($this->accounts)->delete("/client-account/reconciliations/{$rec->id}")->assertForbidden();
});

test('sign-off is refused while the figures do not agree', function () {
    $rec = ($this->rec)(950);
    ($this->as)($this->partner)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertSessionHasErrors('sign_off');
    expect($rec->fresh()->status)->toBe('draft');
});

test('sign-off is refused before the month has ended', function () {
    ($this->txn)('deposit', 10, '2026-12-02', ['cleared_date' => '2026-12-03']);
    $rec = ($this->rec)(910, '2026-12-31');
    $problems = app(ClientAccountReconciliationService::class)->signOffProblems($rec, app(ClientAccountReconciliationService::class)->figures($rec));
    expect($problems)->toContain('The month has not ended yet.');
});

test('entries with no bank account block sign-off until they are put on the bank', function () {
    ($this->txn)('deposit', 75, '2026-11-10', ['bank_account_id' => null, 'cleared_date' => '2026-11-10']);
    $rec = ($this->rec)(1075);

    ($this->as)($this->partner)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertSessionHasErrors('sign_off');
    ($this->as)($this->accounts)->post("/client-account/reconciliations/{$rec->id}/assign")->assertRedirect();
    expect(ClientAccountTransaction::whereNull('bank_account_id')->count())->toBe(0);

    ($this->as)($this->partner)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertSessionHasNoErrors();
    expect($rec->fresh()->status)->toBe('signed_off');
});

test('a debit balance on any case blocks sign-off', function () {
    $other = CourtCase::create(['case_number' => 'CA-2', 'title' => 'Overdrawn', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);
    ($this->txn)('deposit', 100, '2026-11-05', ['case_id' => $other->id, 'cleared_date' => '2026-11-05']);
    ($this->txn)('payment_out', 100, '2026-11-06', ['case_id' => $other->id, 'cleared_date' => '2026-11-06']);
    // Ledgers agree overall but one case is overdrawn while another holds the money.
    ($this->txn)('payment_out', 40, '2026-11-07', ['case_id' => $other->id, 'cleared_date' => '2026-11-07']);
    ($this->txn)('deposit', 40, '2026-11-07', ['cleared_date' => '2026-11-07']);
    $rec = ($this->rec)(1000);

    $f = app(ClientAccountReconciliationService::class)->figures($rec);
    expect($f['bank_difference'])->toBe(0.0)->and($f['ledger_difference'])->toBe(0.0)
        ->and($f['debit_balances']->pluck('case_id')->all())->toBe([$other->id]);
    ($this->as)($this->partner)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertSessionHasErrors('sign_off');
});

test('an earlier unsigned month blocks a later sign-off, and only the latest sign-off can be reopened', function () {
    $oct = ($this->rec)(0, '2026-10-31');
    $nov = ($this->rec)(1000);
    ($this->as)($this->partner)->post("/client-account/reconciliations/{$nov->id}/sign-off")->assertSessionHasErrors('sign_off');

    ($this->as)($this->partner)->post("/client-account/reconciliations/{$oct->id}/sign-off")->assertSessionHasNoErrors();
    ($this->as)($this->partner)->post("/client-account/reconciliations/{$nov->id}/sign-off")->assertSessionHasNoErrors();

    ($this->as)($this->partner)->post("/client-account/reconciliations/{$oct->id}/reopen", ['reason' => 'Fix'])->assertSessionHas('error');
    expect($oct->fresh()->status)->toBe('signed_off');

    ($this->as)($this->partner)->post("/client-account/reconciliations/{$nov->id}/reopen", [])->assertSessionHasErrors('reason');
    ($this->as)($this->accounts)->post("/client-account/reconciliations/{$nov->id}/reopen", ['reason' => 'Fix'])->assertForbidden();
    ($this->as)($this->partner)->post("/client-account/reconciliations/{$nov->id}/reopen", ['reason' => 'Wrong statement'])->assertSessionHasNoErrors();
    expect($nov->fresh()->status)->toBe('draft')->and($nov->fresh()->signed_off_by)->toBeNull();

    // November is open again, October is still locked.
    $service = app(ClientAccountReconciliationService::class);
    expect($service->lockDate($this->bank->id)->toDateString())->toBe('2026-10-31');
    ($this->as)($this->accounts)->post("/client-account/case/{$this->case->id}", [
        'type' => 'deposit', 'txn_date' => '2026-11-15', 'amount' => 50, 'description' => 'Now allowed',
    ])->assertSessionHasNoErrors();
});

test('ledger balances flag debit and dormant balances', function () {
    $old = CourtCase::create(['case_number' => 'CA-OLD', 'title' => 'Old matter', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);
    ($this->txn)('deposit', 500, '2025-01-10', ['case_id' => $old->id]);

    $res = ($this->as)($this->clerk)->get('/client-account/balances?filter=dormant')->assertOk();
    $res->assertSee('CA-OLD')->assertDontSee('CA-1<')->assertSee('Dormant');

    ($this->as)($this->clerk)->get('/client-account/balances')->assertOk()->assertSee('CA-1')->assertSee('1,400.00');
    ($this->as)($this->clerk)->get('/client-account/balances?as_at=2026-11-10')->assertOk()->assertSee('1,500.00');
    ($this->as)($this->clerk)->get('/client-account/balances?as_at=2030-01-01')->assertSessionHasErrors('as_at');
    ($this->as)($this->clerk)->get('/client-account/balances/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('pages and the reconciliation PDF open for viewers, but viewers cannot change anything', function () {
    $rec = ($this->rec)(1000);
    ($this->as)($this->clerk)->get('/client-account/reconciliations')->assertOk()->assertSee('Client Account');
    ($this->as)($this->clerk)->get("/client-account/reconciliations/{$rec->id}")->assertOk()->assertSee('900.00');
    ($this->as)($this->clerk)->get("/client-account/reconciliations/{$rec->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    ($this->as)($this->accounts)->get("/client-account/reconciliations/{$rec->id}")->assertOk();
    ($this->as)($this->partner)->get('/client-account/banks')->assertOk()->assertSee('5140-1111');

    ($this->as)($this->clerk)->put("/client-account/reconciliations/{$rec->id}", ['statement_balance' => 1])->assertForbidden();
    ($this->as)($this->clerk)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertForbidden();
    ($this->as)($this->clerk)->get('/client-account/banks')->assertForbidden();
});

test('another firm cannot see or touch the reconciliation, and its entries are not counted', function () {
    $rec = ($this->rec)(1000);
    $other = Firm::create(['name' => 'Other Firm', 'status' => 'active']);
    $otherBank = BankAccount::create(['firm_id' => $other->id, 'name' => 'Other client', 'type' => 'client', 'is_active' => true]);
    $otherCase = CourtCase::create(['case_number' => 'OF-1', 'title' => 'Other', 'person_in_charge' => 'PIC', 'firm_id' => $other->id]);
    ClientAccountTransaction::create(['firm_id' => $other->id, 'case_id' => $otherCase->id, 'bank_account_id' => $otherBank->id,
        'txn_date' => '2026-11-10', 'type' => 'deposit', 'amount' => 999, 'description' => 'Other firm']);

    $f = app(ClientAccountReconciliationService::class)->figures($rec);
    expect($f['ledger_total'])->toBe(900.0)->and($f['all_client_cash_books'])->toBe(900.0);

    setPermissionsTeamId($other->id);
    Role::findOrCreate('Administrator')->syncPermissions(['view-accounting', 'reconcile-client-account', 'approve-reconciliation']);
    $outsider = User::factory()->create(['firm_id' => $other->id]);
    $outsider->assignRole('Administrator');
    $this->actingAs($outsider)->withSession(['current_firm_id' => $other->id]);
    $this->get("/client-account/reconciliations/{$rec->id}")->assertNotFound();
    $this->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertNotFound();
    $this->post('/client-account/reconciliations', ['bank_account_id' => $this->bank->id, 'month' => '2026-11', 'statement_balance' => 1])
        ->assertSessionHasErrors('bank_account_id');
    $this->delete("/client-account/banks/{$this->bank->id}")->assertNotFound();
    expect($rec->fresh()->status)->toBe('draft');
});

test('a bank account with entries cannot be deleted or change type; an unused one can', function () {
    ($this->as)($this->partner)->delete("/client-account/banks/{$this->bank->id}")->assertSessionHas('error');
    expect(BankAccount::find($this->bank->id))->not->toBeNull();
    ($this->as)($this->partner)->put("/client-account/banks/{$this->bank->id}", ['name' => 'Renamed', 'type' => 'office'])->assertSessionHasErrors('type');

    ($this->as)($this->partner)->post('/client-account/banks', ['name' => 'Second client', 'type' => 'client'])->assertSessionHasNoErrors();
    $second = BankAccount::where('name', 'Second client')->firstOrFail();
    expect($second->firm_id)->toBe($this->firm->id);

    // With two client banks, a new ledger entry must say which one.
    ($this->as)($this->accounts)->post("/client-account/case/{$this->case->id}", [
        'type' => 'deposit', 'txn_date' => '2026-12-01', 'amount' => 50, 'description' => 'Which bank?',
    ])->assertSessionHasErrors('bank_account_id');

    ($this->as)($this->partner)->delete("/client-account/banks/{$second->id}")->assertSessionHasNoErrors();
    expect(BankAccount::find($second->id))->toBeNull();
});


test('a checklist cut short by max_input_vars is not acted on', function () {
    $rec = ($this->rec)(700);
    $this->p1->update(['cleared_date' => '2026-11-25']);

    ($this->as)($this->accounts)->put("/client-account/reconciliations/{$rec->id}", [
        'statement_balance' => '123', 'row_count' => 3, 'rows' => [$this->d1->id => '2026-11-04'],
    ])->assertSessionHas('error');
    expect((float) $rec->fresh()->statement_balance)->toBe(700.0)
        ->and($this->p1->fresh()->cleared_date->toDateString())->toBe('2026-11-25');
});

test('an entry already on a later statement keeps that date when left unticked', function () {
    $this->p1->update(['cleared_date' => '2026-12-02']);
    $rec = ($this->rec)(1000);
    $html = ($this->as)($this->accounts)->get("/client-account/reconciliations/{$rec->id}")->assertOk()->getContent();
    expect($html)->toContain('name="rows['.$this->p1->id.']" value=""')->and($html)->toContain('On a later statement (02/12/2026)');

    ($this->as)($this->accounts)->put("/client-account/reconciliations/{$rec->id}", [
        'statement_balance' => '1000', 'row_count' => 2, 'rows' => [$this->p1->id => '', $this->d2->id => ''],
    ])->assertSessionHasNoErrors();
    expect($this->p1->fresh()->cleared_date->toDateString())->toBe('2026-12-02');
});

test('a current-month checklist never defaults a statement date after today', function () {
    ($this->txn)('deposit', 10, '2026-12-02');
    $rec = ($this->rec)(0, '2026-12-31');
    $html = ($this->as)($this->accounts)->get("/client-account/reconciliations/{$rec->id}")->assertOk()->getContent();

    expect($html)->not->toContain('value="2026-12-31"')->and($html)->toContain('value="2026-12-05"');
});

test('sign-off waits until the day after the month end', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-11-30 09:00'));
    $rec = ($this->rec)(1000);
    ($this->as)($this->partner)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertSessionHasErrors('sign_off');
    expect($rec->fresh()->status)->toBe('draft');

    $this->travelTo(\Carbon\Carbon::parse('2026-12-01 09:00'));
    ($this->as)($this->partner)->post("/client-account/reconciliations/{$rec->id}/sign-off")->assertSessionHasNoErrors();
    expect($rec->fresh()->status)->toBe('signed_off');
});

test('the ledger shows locked entries of an inactive bank as locked', function () {
    ($this->rec)(1000, '2026-11-30', 'signed_off');
    $this->bank->update(['is_active' => false]);
    BankAccount::create(['firm_id' => $this->firm->id, 'name' => 'New client account', 'type' => 'client', 'is_active' => true]);

    $html = ($this->as)($this->accounts)->get("/client-account/case/{$this->case->id}")->assertOk()->getContent();
    // All three November entries show the lock icon, none a Void button.
    expect(substr_count($html, 'signed off up to 30/11/2026: locked'))->toBe(3)
        ->and($html)->not->toContain('title="Void entry"');
});
