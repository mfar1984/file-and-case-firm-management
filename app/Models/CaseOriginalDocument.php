<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Model;

/** An original (physical) document received from a client and held by the firm. */
class CaseOriginalDocument extends Model
{
    use HasFirmScope;

    protected $fillable = [
        'firm_id', 'case_id', 'description', 'received_at', 'received_from', 'location',
        'returned_at', 'returned_to', 'returned_to_ic', 'returned_by', 'notes', 'created_by',
    ];

    protected $casts = [
        'received_at' => 'date',
        'returned_at' => 'date',
    ];

    public function courtCase()
    {
        return $this->belongsTo(CourtCase::class, 'case_id');
    }

    public function returnedBy()
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function isReturned(): bool
    {
        return $this->returned_at !== null;
    }
}
