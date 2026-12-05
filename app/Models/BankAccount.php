<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A bank account of the firm: a client (trust) account or an office account. */
class BankAccount extends Model
{
    use HasFirmScope;

    public const TYPES = [
        'client' => 'Client account (trust)',
        'office' => 'Office account',
    ];

    protected $fillable = ['firm_id', 'name', 'bank_name', 'account_number', 'type', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeClient(Builder $query): Builder
    {
        return $query->where('type', 'client');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function transactions()
    {
        return $this->hasMany(ClientAccountTransaction::class);
    }

    public function reconciliations()
    {
        return $this->hasMany(ClientAccountReconciliation::class);
    }

    /** "Client Account - Maybank 5123..." */
    public function label(): string
    {
        $bank = trim(($this->bank_name ?? '') . ' ' . ($this->account_number ?? ''));

        return $this->name . ($bank !== '' ? ' - ' . $bank : '');
    }
}
