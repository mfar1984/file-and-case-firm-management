<?php

namespace App\Models;

use App\Scopes\FirmScope;
use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A movement in the firm's client (trust) account for a case.
 * Money in: deposit. Money out: payment_out, transfer_to_office, refund.
 */
class ClientAccountTransaction extends Model
{
    use HasFirmScope;

    public const TYPES = [
        'deposit' => ['label' => 'Deposit received', 'sign' => 1],
        'payment_out' => ['label' => 'Payment on client\'s behalf', 'sign' => -1],
        'transfer_to_office' => ['label' => 'Transfer to office account', 'sign' => -1],
        'refund' => ['label' => 'Refund to client', 'sign' => -1],
    ];

    public const METHODS = [
        'cash' => 'Cash',
        'cheque' => 'Cheque',
        'bank_transfer' => 'Bank transfer',
        'online_payment' => 'Online payment',
        'other' => 'Other',
    ];

    protected $fillable = [
        'firm_id', 'case_id', 'txn_date', 'type', 'amount', 'method', 'reference', 'payee',
        'description', 'receipt_id', 'tax_invoice_id', 'created_by', 'voided_at', 'voided_by', 'void_reason',
        'bank_account_id', 'cleared_date', 'cleared_by',
    ];

    protected $casts = [
        'txn_date' => 'date',
        'amount' => 'decimal:2',
        'voided_at' => 'datetime',
        'cleared_date' => 'date',
    ];

    public function courtCase()
    {
        return $this->belongsTo(CourtCase::class, 'case_id');
    }

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class)->withoutGlobalScope(\App\Scopes\FirmScope::class);
    }

    public function receipt()
    {
        return $this->belongsTo(Receipt::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }

    public function isCredit(): bool
    {
        return (self::TYPES[$this->type]['sign'] ?? -1) > 0;
    }

    public function signedAmount(): float
    {
        return (self::TYPES[$this->type]['sign'] ?? -1) * (float) $this->amount;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type]['label'] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

    /** SQL expression for the signed amount, for sums. */
    public static function signedSql(): string
    {
        return "CASE WHEN type = 'deposit' THEN amount ELSE -amount END";
    }

    /** Current balance held for a case (voided entries excluded). */
    public static function balanceForCase(int $caseId, ?int $excludeId = null): float
    {
        return round((float) static::withoutGlobalScope(FirmScope::class)
            ->where('case_id', $caseId)
            ->whereNull('voided_at')
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->sum(\DB::raw(self::signedSql())), 2);
    }

    /**
     * How much can leave the account on $date without the balance going below
     * zero on that day or any later day (voided entries excluded).
     */
    public static function headroom(int $caseId, string $date, ?int $excludeId = null): float
    {
        $rows = static::withoutGlobalScope(FirmScope::class)
            ->where('case_id', $caseId)
            ->whereNull('voided_at')
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->orderBy('txn_date')->orderBy('id')
            ->get(['id', 'type', 'amount', 'txn_date']);

        $running = 0.0;
        $endOfDay = 0.0;
        $min = null;
        foreach ($rows as $row) {
            $running += $row->signedAmount();
            $d = $row->txn_date->toDateString();
            if ($d <= $date) {
                $endOfDay = $running;
            }
            if ($d >= $date) {
                $min = $min === null ? $running : min($min, $running);
            }
        }

        return round(min($endOfDay, $min ?? $endOfDay), 2);
    }
}
