<?php

namespace App\Support;

use App\Models\CourtCase;

/**
 * A case opened from another one ("Buka kes berkaitan"): an appeal, a bankruptcy
 * or winding-up petition after judgment, separate enforcement proceedings, or
 * any other related file. The new case keeps cases.related_case_id and
 * cases.relation_type; prefill() suggests how to fill the new case form.
 */
class CaseRelation
{
    public const TYPES = [
        'appeal' => 'Rayuan (Appeal)',
        'bankruptcy' => 'Kebankrapan (Bankruptcy)',
        'winding_up' => 'Penggulungan (Winding-up)',
        'enforcement' => 'Penguatkuasaan (Enforcement)',
        'other' => 'Lain-lain (Other)',
    ];

    /** Short labels for badges and links. */
    public const SHORT = [
        'appeal' => 'Rayuan',
        'bankruptcy' => 'Kebankrapan',
        'winding_up' => 'Penggulungan',
        'enforcement' => 'Penguatkuasaan',
        'other' => 'Berkaitan',
    ];

    /** Appeals go one court up. */
    private const COURT_ABOVE = [
        'mahkamah_majistret' => 'mahkamah_tinggi',
        'mahkamah_sesyen' => 'mahkamah_tinggi',
        'mahkamah_tinggi' => 'mahkamah_rayuan',
        'mahkamah_rayuan' => 'mahkamah_persekutuan',
    ];

    public static function label(?string $type): string
    {
        return self::TYPES[$type] ?? self::TYPES['other'];
    }

    public static function short(?string $type): string
    {
        return self::SHORT[$type] ?? self::SHORT['other'];
    }

    public static function valid(?string $type): bool
    {
        return $type !== null && isset(self::TYPES[$type]);
    }

    /**
     * Suggested values for a new case opened from $from:
     *  - client_side: the side we act for in the new case;
     *  - client_role / our_role / opposing_role: roles to start with (only used
     *    when the section offers them);
     *  - jurisdiction, case_type_code, description.
     */
    public static function prefill(CourtCase $from, string $type): array
    {
        $side = $from->client_side;
        $result = $from->judgment_result;
        $weWon = in_array($result, ['won', 'settled', 'partial'], true);
        $weLost = $result === 'lost';

        $out = [
            'client_side' => $side,
            'our_role' => null,
            'opposing_role' => null,
            'jurisdiction' => $from->jurisdiction,
            'case_type_code' => null,
            'description' => self::short($type).' berkaitan kes '.$from->case_number.'.',
        ];

        switch ($type) {
            case 'appeal':
                // Whoever lost appeals: the appellant is the applicant side of the appeal.
                if ($result === 'lost' || $result === 'partial') {
                    $out['client_side'] = 'applicant';
                } elseif ($result === 'won' || $result === 'settled') {
                    $out['client_side'] = 'respondent';
                }
                $out['our_role'] = $out['client_side'] === 'applicant' ? 'Appellant' : ($out['client_side'] === 'respondent' ? 'Respondent' : null);
                $out['opposing_role'] = $out['client_side'] === 'applicant' ? 'Respondent' : ($out['client_side'] === 'respondent' ? 'Appellant' : null);
                $out['jurisdiction'] = self::COURT_ABOVE[$from->jurisdiction] ?? $from->jurisdiction;
                $out['description'] = 'Rayuan terhadap keputusan dalam kes '.$from->case_number
                    .($from->judgment_date ? ' bertarikh '.$from->judgment_date->format('d/m/Y') : '').'.';
                break;

            case 'bankruptcy':
            case 'winding_up':
            case 'enforcement':
                // The judgment creditor petitions or enforces against the debtor.
                if ($weWon) {
                    $out['client_side'] = 'applicant';
                } elseif ($weLost) {
                    $out['client_side'] = 'respondent';
                }
                $out['our_role'] = $out['client_side'] === 'applicant' ? 'Judgment Creditor' : ($out['client_side'] === 'respondent' ? 'Judgment Debtor' : null);
                $out['opposing_role'] = $out['client_side'] === 'applicant' ? 'Judgment Debtor' : ($out['client_side'] === 'respondent' ? 'Judgment Creditor' : null);
                if ($type !== 'enforcement') {
                    $out['jurisdiction'] = 'mahkamah_tinggi';
                    $out['case_type_code'] = 'HN';
                }
                $out['description'] = ($type === 'enforcement' ? 'Penguatkuasaan penghakiman' : self::short($type).' berikutan penghakiman')
                    .' dalam kes '.$from->case_number.'.';
                break;
        }

        return $out;
    }
}
