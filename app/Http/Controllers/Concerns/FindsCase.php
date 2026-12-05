<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CourtCase;
use Illuminate\Http\RedirectResponse;

/** Load a case the current user may see, and redirect back to a section of its page. */
trait FindsCase
{
    protected function findCase($id): CourtCase
    {
        $user = auth()->user();
        $query = $user->hasRole('Super Administrator') && ! session('current_firm_id')
            ? CourtCase::withoutFirmScope()
            : CourtCase::query();

        return $query->findOrFail($id);
    }

    protected function backToCase(CourtCase $case, string $anchor, string $message, string $type = 'success'): RedirectResponse
    {
        return redirect()->to(route('case.show', $case->id) . '#' . $anchor)->with($type, $message);
    }
}
