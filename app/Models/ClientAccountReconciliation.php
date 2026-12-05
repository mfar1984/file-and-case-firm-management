<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Monthly reconciliation of a client bank account: bank statement balance
 * +/- uncleared items = cash book balance = total of client ledger balances.
 * Once signed off, entries dated in the month (and before) are locked.
 */
class ClientAccountReconciliation extends Model
{
    use HasFirmScope;

    protected $fillable = [
        'firm_id', 'bank_account_id', 'period_end', 'statement_balance', 'cash_book_balance',
        'uncleared_deposits', 'unpresented_payments', 'ledger_total', 'notes', 'status',
        'prepared_by', 'signed_off_by', 'signed_off_at',
    ];

    protected $casts = [
        'period_end' => 'date',
        'statement_balance' => 'decimal:2',
        'cash_book_balance' => 'decimal:2',
        'uncleared_deposits' => 'decimal:2',
        'unpresented_payments' => 'decimal:2',
        'ledger_total' => 'decimal:2',
        'signed_off_at' => 'datetime',
    ];

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class)->withoutGlobalScope(\App\Scopes\FirmScope::class);
    }

    public function preparedBy()
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function signedOffBy()
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function isSignedOff(): bool
    {
        return $this->status === 'signed_off';
    }
}
