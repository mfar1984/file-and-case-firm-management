<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\CaseWorkflow;
use App\Models\PublicHoliday;
use App\Scopes\FirmScope;
use App\Services\WorkflowService;
use App\Services\WorkingCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings > Global Config: the page itself, plus the firm's working days
 * (weekend days and public holidays) used for workflow SLA deadlines.
 */
class WorkingCalendarController extends Controller
{
    public function globalConfig(): View
    {
        $calendarFirmId = $this->firmId();
        $weekend = WorkingCalendar::parseWeekend((string) (DB::table('firms')->where('id', $calendarFirmId)->value('weekend_days') ?? '0,6'));
        $holidays = $calendarFirmId ? PublicHoliday::orderBy('holiday_date')->get() : collect();

        return view('settings.global', compact('calendarFirmId', 'weekend', 'holidays'));
    }

    public function updateWeekend(Request $request): RedirectResponse
    {
        $data = $request->validate(['weekend' => ['nullable', 'array'], 'weekend.*' => ['integer', 'between:0,6']]);
        $days = array_values(array_unique(array_map('intval', $data['weekend'] ?? [])));
        if (count($days) >= 7) {
            return $this->back()->withErrors(['weekend' => 'At least one working day is needed.']);
        }
        $firmId = $this->firmId() ?? abort(422, 'Select a firm first.');

        DB::table('firms')->where('id', $firmId)->update(['weekend_days' => implode(',', $days)]);
        $this->recalculateOpenWorkflows($firmId);

        return $this->back()->with('success', 'Weekend days saved. Open deadlines were recalculated.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $firmId = $this->firmId() ?? abort(422, 'Select a firm first.');
        $data = $request->validate([
            'holiday_date' => ['required', 'date', Rule::unique('public_holidays')->where('firm_id', $firmId)],
            'name' => ['required', 'string', 'max:255'],
        ], ['holiday_date.unique' => 'There is already a holiday on that date.']);

        PublicHoliday::create($data + ['firm_id' => $firmId]);
        $this->recalculateOpenWorkflows($firmId);

        return $this->back()->with('success', 'Public holiday added. Open deadlines were recalculated.');
    }

    public function destroyHoliday(PublicHoliday $holiday): RedirectResponse
    {
        $firmId = $holiday->firm_id;
        $holiday->delete();
        $this->recalculateOpenWorkflows($firmId);

        return $this->back()->with('success', 'Public holiday removed. Open deadlines were recalculated.');
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('settings.global') . '#working-days');
    }

    private function recalculateOpenWorkflows(int $firmId): void
    {
        WorkingCalendar::forget($firmId);
        $service = app(WorkflowService::class);
        CaseWorkflow::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $firmId)
            ->whereNull('completed_at')
            ->get()
            ->each(fn ($wf) => $service->recalculate($wf));
    }

    private function firmId(): ?int
    {
        $id = session('current_firm_id') ?? auth()->user()->firm_id;

        return $id ? (int) $id : null;
    }
}
