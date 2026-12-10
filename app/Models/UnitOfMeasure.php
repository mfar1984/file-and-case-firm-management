<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A unit of measure for document lines (quotation, tax invoice, bill, voucher).
 * The code is what is saved on the line and printed on the document.
 */
class UnitOfMeasure extends Model
{
    use HasFirmScope;

    protected $table = 'units_of_measure';

    protected $fillable = ['code', 'description', 'sort_order', 'status', 'firm_id'];

    protected $casts = ['sort_order' => 'integer'];

    /** code => description; the units the forms offered before, plus "copy". */
    public const DEFAULTS = [
        'lot' => 'Lump sum',
        'unit' => 'Per unit',
        'hour' => 'Per hour',
        'day' => 'Per day',
        'week' => 'Per week',
        'month' => 'Per month',
        'piece' => 'Per piece',
        'set' => 'Per set',
        'copy' => 'Per copy of a document',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('code');
    }

    /** Give a firm the default units, adding only the codes it doesn't have yet. */
    public static function installDefaults(int $firmId): void
    {
        $have = DB::table('units_of_measure')->where('firm_id', $firmId)->pluck('code')->map(fn ($c) => mb_strtolower($c))->all();
        $now = now();
        $order = 0;
        $rows = [];
        foreach (self::DEFAULTS as $code => $description) {
            $order += 10;
            if (! in_array($code, $have, true)) {
                $rows[] = ['code' => $code, 'description' => $description, 'sort_order' => $order, 'status' => 'active',
                    'firm_id' => $firmId, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        if ($rows) {
            DB::table('units_of_measure')->insert($rows);
        }
    }

    /**
     * The codes to offer in a line's UOM dropdown for the current firm: its active units,
     * plus any $keep values (a document's saved units, the form's default) so editing an
     * old document never silently changes a unit the firm has since removed.
     *
     * @param  iterable<string|null>  $keep
     */
    public static function optionsFor(iterable $keep = []): Collection
    {
        $codes = static::active()->ordered()->pluck('code')->unique()->values();

        $extra = collect($keep)->filter(fn ($c) => is_string($c) && trim($c) !== '')->map(fn ($c) => trim($c))
            ->reject(fn ($c) => $codes->contains($c))->unique();

        return $codes->concat($extra)->values();
    }
}
