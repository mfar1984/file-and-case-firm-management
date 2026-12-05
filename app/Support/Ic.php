<?php

namespace App\Support;

/**
 * One way to compare IC / passport / SSM numbers: upper case, without spaces,
 * dashes or slashes ("900101-14-5555" == "900101145555").
 */
class Ic
{
    public static function normalise(?string $value): string
    {
        return strtoupper(str_replace([' ', '-', '/'], '', trim((string) $value)));
    }

    /** SQL expression that normalises a column the same way, for WHERE clauses. */
    public static function sqlNormalised(string $column): string
    {
        return "REPLACE(REPLACE(REPLACE(UPPER({$column}), '-', ''), ' ', ''), '/', '')";
    }
}
