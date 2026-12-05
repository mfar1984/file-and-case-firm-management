<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Client extends Model
{
    use HasFactory, LogsActivity, HasFirmScope;

    protected $fillable = [
        'name',
        'ic_passport',
        'phone',
        'email',
        'tin_no',
        'job',
        'salary',
        'dependent',
        'family_contact_name',
        'family_contact_phone',
        'family_address',
        'agent_banker',
        'financier_bank',
        'lawyers_parties',
        'notes',
        'client_code',
        'party_type',
        'identity_type',
        'gender',
        'nationality',
        'race',
        'fax',
        'mobile',
        'user_id',
        'firm_id',
    ];

    protected $casts = [
        'is_banned' => 'boolean',
        'salary' => 'decimal:2',
        'kyc_verified_at' => 'date',
        'kyc_review_date' => 'date',
        'is_pep' => 'boolean',
    ];

    /** Months until the next KYC review, by risk rating (AMLA risk-based approach). */
    public const KYC_REVIEW_MONTHS = ['low' => 36, 'medium' => 24, 'high' => 12];

    public function kycDocuments()
    {
        return $this->hasMany(ClientDocument::class)->latest();
    }

    /** verified | review_due | pending | rejected */
    public function kycState(): string
    {
        $status = $this->kyc_status ?: 'pending';
        if ($status === 'verified' && $this->kyc_review_date && $this->kyc_review_date->lt(today())) {
            return 'review_due';
        }

        return $status;
    }

    public function kycIsCurrent(): bool
    {
        return $this->kycState() === 'verified';
    }

    /** @return array{label: string, class: string, icon: string} */
    public function kycBadge(): array
    {
        return match ($this->kycState()) {
            'verified' => ['label' => 'KYC verified', 'class' => 'bg-green-100 text-green-800', 'icon' => 'verified_user'],
            'review_due' => ['label' => 'KYC review due', 'class' => 'bg-amber-100 text-amber-800', 'icon' => 'update'],
            'rejected' => ['label' => 'KYC rejected', 'class' => 'bg-red-100 text-red-800', 'icon' => 'gpp_bad'],
            default => ['label' => 'KYC pending', 'class' => 'bg-gray-100 text-gray-700', 'icon' => 'pending'],
        };
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Client $client) {
            if (empty($client->client_code)) {
                $nextId = (Client::max('id') ?? 0) + 1;
                $client->client_code = 'CL-' . str_pad((string)$nextId, 3, '0', STR_PAD_LEFT);
            }
        });
    }

    public function getStatusBadgeColorAttribute(): string
    {
        return $this->is_banned ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800';
    }

    /**
     * Get all addresses for the client.
     */
    public function addresses()
    {
        return $this->hasMany(ClientAddress::class);
    }

    /**
     * Get the primary address for the client.
     */
    public function primaryAddress()
    {
        return $this->hasOne(ClientAddress::class)->where('is_primary', true);
    }

    /** Case parties linked to this client (cases where the firm acts for them). */
    public function caseParties()
    {
        return $this->hasMany(CaseParty::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Shape used by the case form's client picker. */
    public function toCaseOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'ic' => $this->ic_passport ?? '',
            'phone' => $this->phone ?? '',
            'email' => $this->email ?? '',
            'gender' => $this->gender ?? '',
            'nationality' => $this->nationality ?? '',
        ];
    }



    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'ic_passport', 'phone', 'email', 'job'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
