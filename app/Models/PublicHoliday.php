<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Model;

class PublicHoliday extends Model
{
    use HasFirmScope;

    protected $fillable = ['firm_id', 'holiday_date', 'name'];

    protected $casts = ['holiday_date' => 'date'];
}
