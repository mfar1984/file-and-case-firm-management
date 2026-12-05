<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * A firm's working days: weekend days (firms.weekend_days, Carbon dayOfWeek
 * numbers) and its public holidays. Used for SLA deadlines.
 */
class WorkingCalendar
{
    /** @var array<int, self> */
    private static array $cache = [];

    /** @param int[] $weekend @param array<string, true> $holidays */
    public function __construct(private array $weekend, private array $holidays)
    {
    }

    public static function forFirm(?int $firmId): self
    {
        if (! $firmId) {
            return new self([0, 6], []);
        }
        if (! isset(self::$cache[$firmId])) {
            $weekend = (string) (DB::table('firms')->where('id', $firmId)->value('weekend_days') ?? '0,6');
            $holidays = DB::table('public_holidays')->where('firm_id', $firmId)->pluck('holiday_date')
                ->mapWithKeys(fn ($d) => [Carbon::parse($d)->toDateString() => true])->all();
            self::$cache[$firmId] = new self(self::parseWeekend($weekend), $holidays);
        }

        return self::$cache[$firmId];
    }

    public static function forget(?int $firmId = null): void
    {
        if ($firmId) {
            unset(self::$cache[$firmId]);
        } else {
            self::$cache = [];
        }
    }

    /** @return int[] */
    public static function parseWeekend(string $value): array
    {
        return array_values(array_unique(array_map('intval', array_filter(explode(',', $value), fn ($d) => $d !== '' && is_numeric($d) && $d >= 0 && $d <= 6))));
    }

    public function isWorkingDay(CarbonInterface $date): bool
    {
        return ! in_array($date->dayOfWeek, $this->weekend, true) && ! isset($this->holidays[$date->toDateString()]);
    }

    /** Move to the next working day if the date is a weekend or holiday. */
    public function rollForward(CarbonInterface $date): Carbon
    {
        $d = Carbon::parse($date)->startOfDay();
        for ($i = 0; $i < 366 && ! $this->isWorkingDay($d); $i++) {
            $d->addDay();
        }

        return $d;
    }

    public function addWorkingDays(CarbonInterface $date, int $days): Carbon
    {
        $d = Carbon::parse($date)->startOfDay();
        if (count($this->weekend) >= 7) {
            return $d->addDays($days);
        }
        while ($days > 0) {
            $d->addDay();
            if ($this->isWorkingDay($d)) {
                $days--;
            }
        }

        return $d;
    }
}
