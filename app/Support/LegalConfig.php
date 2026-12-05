<?php

namespace App\Support;

/** Small helpers over config/legal.php. */
class LegalConfig
{
    /** @return array{applicant: array{label:string, roles:string[]}, respondent: array{label:string, roles:string[]}} */
    public static function sides(?string $sectionCode): array
    {
        $roles = config('legal.party_roles');

        return $roles[strtoupper((string) $sectionCode)] ?? $roles['default'];
    }

    /** Every role for a section, both sides, for the "our client's role" choice. */
    public static function allRoles(?string $sectionCode): array
    {
        $sides = self::sides($sectionCode);

        return array_values(array_unique(array_merge($sides['applicant']['roles'], $sides['respondent']['roles'])));
    }

    public static function retentionYears(?string $sectionCode): int
    {
        $years = config('legal.retention_years');

        return (int) ($years[strtoupper((string) $sectionCode)] ?? $years['default']);
    }

    public static function isClosedStatusName(?string $name): bool
    {
        return $name !== null && (bool) preg_match(config('legal.closed_status_pattern'), $name);
    }

    public static function categories(): array
    {
        return config('legal.calendar_categories');
    }

    /** Categories a user can choose for an event (not the virtual ones). */
    public static function selectableCategories(): array
    {
        return array_filter(self::categories(), fn ($c) => empty($c['virtual']));
    }

    public static function category(?string $key): array
    {
        $all = self::categories();

        return $all[$key] ?? $all['other'];
    }

    /** @return string[] */
    public static function courtCategories(): array
    {
        return array_keys(array_filter(self::categories(), fn ($c) => ! empty($c['court'])));
    }
}
