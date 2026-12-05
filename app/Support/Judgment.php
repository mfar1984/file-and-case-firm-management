<?php

namespace App\Support;

use App\Models\CourtCase;
use App\Services\WorkingCalendar;
use Carbon\Carbon;

/**
 * Court judgment recorded on a case (B5): result, court level and the
 * Notice of Appeal deadline that follows from them.
 */
class Judgment
{
    /** Result from our client's point of view. */
    public const RESULTS = [
        'won' => 'Won (Menang)',
        'lost' => 'Lost (Kalah)',
        'partial' => 'Partly won (Sebahagian)',
        'settled' => 'Settled / consent (Selesai / Persetujuan)',
    ];

    /** Court that gave the decision. */
    public const COURT_LEVELS = [
        'rendah' => 'Subordinate Court (Mahkamah Majistret / Sesyen)',
        'tinggi' => 'High Court (Mahkamah Tinggi)',
        'rayuan' => 'Court of Appeal (Mahkamah Rayuan)',
        'persekutuan' => 'Federal Court (Mahkamah Persekutuan)',
    ];

    /** Levels whose decision can be appealed further (with a deadline). */
    private const APPEALABLE = ['rendah', 'tinggi', 'rayuan'];

    /** Court level guessed from the case jurisdiction, or null. */
    public static function levelFromJurisdiction(?string $jurisdiction): ?string
    {
        return match ($jurisdiction) {
            'mahkamah_majistret', 'mahkamah_sesyen' => 'rendah',
            'mahkamah_tinggi' => 'tinggi',
            'mahkamah_rayuan' => 'rayuan',
            'mahkamah_persekutuan' => 'persekutuan',
            default => null,
        };
    }

    /** Short description of the appeal period for a court level. */
    public static function appealRule(?string $level): ?string
    {
        return match ($level) {
            'rendah' => '14 days from the decision of a Subordinate Court',
            'tinggi' => '1 month from the decision of the High Court',
            'rayuan' => '1 month from the decision of the Court of Appeal (leave to the Federal Court)',
            'persekutuan' => 'no further appeal from the Federal Court',
            default => null,
        };
    }

    /**
     * Last day to file (or apply for leave to file) an appeal, counted in calendar
     * days / months from the judgment date and moved to the next working day.
     * Null when the date or the court level is unknown.
     */
    public static function appealDeadline(?Carbon $judgmentDate, ?string $level, ?int $firmId): ?Carbon
    {
        if (! $judgmentDate || ! in_array($level, self::APPEALABLE, true)) {
            return null;
        }
        $date = $level === 'rendah'
            ? $judgmentDate->copy()->addDays(14)
            : $judgmentDate->copy()->addMonthNoOverflow();

        return WorkingCalendar::forFirm($firmId)->rollForward($date);
    }

    public static function caseDeadline(CourtCase $case): ?Carbon
    {
        return self::appealDeadline($case->judgment_date, $case->court_level, $case->firm_id);
    }
}
