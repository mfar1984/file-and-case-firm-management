<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Model;

/** Identification / due-diligence document kept for a client (KYC). */
class ClientDocument extends Model
{
    use HasFirmScope;

    /** Private disk shared with case documents. */
    public const DISK = CaseFile::DISK;

    public const TYPES = [
        'nric' => 'NRIC (MyKad) copy',
        'passport' => 'Passport copy',
        'company_registration' => 'Company registration (SSM / Form 9, 24, 49)',
        'proof_of_address' => 'Proof of address',
        'source_of_funds' => 'Source of funds evidence',
        'authorisation' => 'Board resolution / authorisation',
        'other' => 'Other',
    ];

    protected $fillable = [
        'firm_id', 'client_id', 'document_type', 'file_name', 'file_path', 'mime_type', 'file_size', 'expiry_date', 'uploaded_by',
    ];

    protected $casts = [
        'expiry_date' => 'date',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->document_type] ?? ucfirst(str_replace('_', ' ', $this->document_type));
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(today());
    }
}
