<?php

namespace App\Http\Controllers;

use App\Models\CourtCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Closed files and their retention dates (Bar Council Rule 18.01). */
class CaseArchiveController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->input('filter') === 'due' ? 'due' : 'all';
        $search = trim((string) $request->input('search'));

        $base = CourtCase::whereNotNull('closed_at');
        $dueCount = (clone $base)->whereNotNull('retention_until')->whereDate('retention_until', '<=', today())->count();
        $totalCount = (clone $base)->count();

        $cases = $base->with(['caseStatus', 'sectionType'])
            ->when($filter === 'due', fn ($q) => $q->whereNotNull('retention_until')->whereDate('retention_until', '<=', today()))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('case_number', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")))
            ->orderByRaw('retention_until is null, retention_until asc')
            ->paginate(25)
            ->withQueryString();

        return view('case-archive', compact('cases', 'filter', 'search', 'dueCount', 'totalCount'));
    }

    public function updateRetention(Request $request, $id): RedirectResponse
    {
        $user = auth()->user();
        $query = $user->hasRole('Super Administrator') && ! session('current_firm_id') ? CourtCase::withoutFirmScope() : CourtCase::query();
        $case = $query->whereNotNull('closed_at')->findOrFail($id);

        $data = $request->validate([
            'retention_until' => ['required', 'date', 'after_or_equal:'.$case->closed_at->toDateString()],
        ]);

        $old = $case->retention_until?->toDateString();
        $case->forceFill(['retention_until' => $data['retention_until']])->save();

        activity()->causedBy($user)->performedOn($case)
            ->withProperties(['old' => $old, 'new' => $data['retention_until']])
            ->log('Retention date changed');

        return back()->with('success', 'Retention date updated.');
    }
}
