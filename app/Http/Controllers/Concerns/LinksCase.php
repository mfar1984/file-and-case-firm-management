<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CourtCase;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Shared helpers for documents (vouchers, bills) that can be charged to a case.
 */
trait LinksCase
{
    /** Firm a new record will belong to (mirrors HasFirmScope::creating). */
    protected function newRecordFirmId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->hasRole('Super Administrator') && session('current_firm_id')) {
            return (int) session('current_firm_id');
        }

        return $user?->firm_id;
    }

    /** Cases selectable for a record belonging to $firmId. */
    protected function caseOptions(?int $firmId): Collection
    {
        if (!$firmId) {
            return collect();
        }

        return CourtCase::forFirm($firmId)
            ->orderByDesc('id')
            ->get(['id', 'case_number', 'title']);
    }

    /** Validate the optional case_id input: it must be a case of the same firm. */
    protected function validatedCaseId(Request $request, ?int $firmId): ?int
    {
        $caseId = $request->input('case_id');
        if ($caseId === null || $caseId === '') {
            return null;
        }

        $exists = $firmId && ctype_digit((string) $caseId)
            && CourtCase::forFirm($firmId)->whereKey((int) $caseId)->exists();

        if (!$exists) {
            throw ValidationException::withMessages(['case_id' => 'The selected case is not valid for this firm.']);
        }

        return (int) $caseId;
    }
}
