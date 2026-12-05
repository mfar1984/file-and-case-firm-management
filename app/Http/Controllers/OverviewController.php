<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\CaseFile;
use App\Models\CaseParty;
use App\Models\CaseStatus;
use App\Models\Client;
use App\Models\CourtCase;
use App\Models\Partner;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class OverviewController extends Controller
{
    /** Invoices that still expect payment (not draft, paid or cancelled). */
    private const OPEN_INVOICE_STATUSES = ['sent', 'partially_paid', 'overdue'];

    public function index(Request $request)
    {
        $user = auth()->user();

        if ($user->hasRole('Client')) {
            return $this->clientOverview($user);
        }

        $period = $request->get('period', 'this_month');

        return $this->staffOverview($user, $this->getDateRange($period, $request));
    }

    /**
     * Groups the firm's case statuses by what they mean, using their names
     * (Consultation, Quotation, Open file, Proceed, Closed file, Cancel, ...).
     *
     * @return array{pending: int[], active: int[], closed: int[]}
     */
    private function statusGroups(Collection $statuses): array
    {
        $groups = ['pending' => [], 'active' => [], 'closed' => []];

        foreach ($statuses as $status) {
            $name = strtolower($status->name);

            if (str_contains($name, 'close') || str_contains($name, 'cancel') || str_contains($name, 'complete')) {
                $groups['closed'][] = $status->id;
            } elseif (str_contains($name, 'consult') || str_contains($name, 'quotation') || str_contains($name, 'pending')) {
                $groups['pending'][] = $status->id;
            } else {
                $groups['active'][] = $status->id;
            }
        }

        return $groups;
    }

    /**
     * Overview for the Client role - only their own cases.
     */
    private function clientOverview($user)
    {
        $client = Client::where('user_id', $user->id)->first()
            ?? Client::where('email', $user->email)->first();

        if ($client) {
            $clientCaseIds = CaseParty::where(function ($query) use ($client, $user) {
                $query->where('name', 'LIKE', '%'.$client->name.'%')
                    ->orWhere('ic_passport', $client->ic_passport)
                    ->orWhere('email', $user->email);
            })->pluck('case_id')->unique()->toArray();
        } else {
            $clientCaseIds = CaseParty::where('email', $user->email)
                ->pluck('case_id')->unique()->toArray();
        }

        $groups = $this->statusGroups(CaseStatus::all());
        $cases = fn () => CourtCase::whereIn('id', $clientCaseIds);

        $recentCases = $cases()->with(['caseStatus', 'sectionType'])
            ->orderBy('updated_at', 'desc')
            ->limit(5)
            ->get();

        $upcomingHearings = CalendarEvent::whereIn('case_id', $clientCaseIds)
            ->with('case')
            ->where('start_date', '>=', now())
            ->orderBy('start_date', 'asc')
            ->limit(5)
            ->get();

        return view('overview', [
            'isClient' => true,
            'clientName' => $client ? $client->name : $user->name,
            'totalCases' => $cases()->count(),
            'activeCases' => $cases()->whereIn('case_status_id', $groups['active'])->count(),
            'pendingCases' => $cases()->whereIn('case_status_id', $groups['pending'])->count(),
            'closedCases' => $cases()->whereIn('case_status_id', $groups['closed'])->count(),
            'recentCases' => $recentCases,
            'upcomingHearings' => $upcomingHearings,
        ]);
    }

    /**
     * Overview for staff and admins - the whole firm.
     */
    private function staffOverview($user, array $dateRange)
    {
        [$start, $end] = [$dateRange['start'], $dateRange['end']];

        $statuses = CaseStatus::orderBy('id')->get();
        $groups = $this->statusGroups($statuses);

        // Case counts per status, for the status chart.
        $countsByStatus = CourtCase::selectRaw('case_status_id, count(*) as total')
            ->groupBy('case_status_id')
            ->pluck('total', 'case_status_id');

        $statusBreakdown = $statuses->map(fn ($status) => [
            'name' => $status->name,
            'color' => $status->color ?: 'gray',
            'count' => (int) ($countsByStatus[$status->id] ?? 0),
        ]);

        $data = [
            'isClient' => false,
            'dateRange' => $dateRange,
            'totalCases' => CourtCase::count(),
            'newCases' => CourtCase::whereBetween('created_at', [$start, $end])->count(),
            'activeCases' => CourtCase::whereNotIn('case_status_id', $groups['closed'])->count(),
            'totalClients' => Client::count(),
            'newClients' => Client::whereBetween('created_at', [$start, $end])->count(),
            'totalPartners' => Partner::count(),
            'statusBreakdown' => $statusBreakdown,
            'statusMax' => max(1, $statusBreakdown->max('count') ?? 0),
            'recentCases' => CourtCase::with(['caseStatus', 'sectionType'])
                ->orderBy('updated_at', 'desc')
                ->limit(5)
                ->get(),
            'upcomingHearings' => CalendarEvent::with('case')
                ->where('start_date', '>=', now())
                ->orderBy('start_date', 'asc')
                ->limit(5)
                ->get(),
            'finance' => null,
            'checkedOutFiles' => null,
        ];

        if ($user->can('view-accounting')) {
            $data['finance'] = $this->financeSummary($start, $end);
        }

        // Workflow steps that are overdue or due in the next 14 days
        $data['deadlines'] = null;
        if ($user->can('view-cases')) {
            $open = \App\Models\CaseWorkflowStep::where('status', 'pending')
                ->whereNotNull('due_date')
                ->whereHas('workflow', fn ($q) => $q->whereNull('completed_at'));
            $data['deadlines'] = [
                'overdue' => (clone $open)->whereDate('due_date', '<', today())->count(),
                'soon' => (clone $open)->whereBetween('due_date', [today()->toDateString(), today()->addDays(7)->toDateString()])->count(),
                'items' => (clone $open)->whereDate('due_date', '<=', today()->addDays(14))
                    ->with('workflow.case')
                    ->orderBy('due_date')
                    ->limit(8)
                    ->get()
                    ->filter(fn ($s) => $s->workflow?->case),
            ];
        }

        if ($user->can('view-files')) {
            $out = CaseFile::where('status', 'OUT');
            $data['checkedOutFiles'] = [
                'count' => (clone $out)->count(),
                'overdue' => (clone $out)->whereNotNull('expected_return')
                    ->whereDate('expected_return', '<', today())->count(),
                'items' => (clone $out)->orderByRaw('expected_return is null, expected_return asc')
                    ->limit(5)->get(),
            ];
        }

        return view('overview', $data);
    }

    /**
     * Money figures: invoiced and collected in the period, plus what is
     * outstanding and overdue right now.
     */
    private function financeSummary(Carbon $start, Carbon $end): array
    {
        $paidPerInvoice = Receipt::where('status', '!=', 'cancelled')
            ->whereNotNull('tax_invoice_id')
            ->selectRaw('tax_invoice_id, sum(amount_paid) as paid')
            ->groupBy('tax_invoice_id')
            ->pluck('paid', 'tax_invoice_id');

        $openInvoices = TaxInvoice::whereIn('status', self::OPEN_INVOICE_STATUSES)
            ->orderBy('due_date')
            ->get()
            ->each(function ($invoice) use ($paidPerInvoice) {
                $invoice->balance = max(0, (float) $invoice->total - (float) ($paidPerInvoice[$invoice->id] ?? 0));
            })
            ->filter(fn ($invoice) => $invoice->balance > 0);

        $overdue = $openInvoices->filter(fn ($invoice) => $invoice->due_date && Carbon::parse($invoice->due_date)->lt(today()));

        $pendingQuotations = Quotation::where('status', 'pending');

        return [
            'invoiced' => (float) TaxInvoice::whereNotIn('status', ['draft', 'cancelled'])
                ->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])
                ->sum('total'),
            'collected' => (float) Receipt::where('status', '!=', 'cancelled')
                ->whereBetween('receipt_date', [$start->toDateString(), $end->toDateString()])
                ->sum('amount_paid'),
            'outstanding' => (float) $openInvoices->sum('balance'),
            'outstandingCount' => $openInvoices->count(),
            'overdue' => (float) $overdue->sum('balance'),
            'overdueCount' => $overdue->count(),
            'overdueInvoices' => $overdue->take(5)->values(),
            'pendingQuotations' => (clone $pendingQuotations)->count(),
            'pendingQuotationsTotal' => (float) (clone $pendingQuotations)->sum('total'),
        ];
    }

    /**
     * Date range for the period filter.
     *
     * @return array{start: Carbon, end: Carbon, label: string}
     */
    private function getDateRange($period, Request $request): array
    {
        $now = Carbon::now();

        [$start, $end] = match ($period) {
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_3_months' => [$now->copy()->subMonthsNoOverflow(2)->startOfMonth(), $now->copy()->endOfMonth()],
            'last_6_months' => [$now->copy()->subMonthsNoOverflow(5)->startOfMonth(), $now->copy()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'custom' => [
                $this->parseDate($request->get('start_date')) ?? $now->copy()->startOfMonth(),
                $this->parseDate($request->get('end_date')) ?? $now->copy()->endOfMonth(),
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        $start = $start->startOfDay();
        $end = $end->endOfDay();

        return [
            'start' => $start,
            'end' => $end,
            'label' => $start->format('d M Y').' – '.$end->format('d M Y'),
        ];
    }

    private function parseDate($value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
