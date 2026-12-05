@extends('layouts.app')

@section('breadcrumb')
    Overview
@endsection

@php
    $isClient = $isClient ?? false;

    // Tailwind class names written out in full so the build keeps them.
    $tones = [
        'blue'   => ['bar' => 'bg-blue-500',   'badge' => 'bg-blue-100 text-blue-800',     'icon' => 'bg-blue-100 text-blue-600'],
        'green'  => ['bar' => 'bg-green-500',  'badge' => 'bg-green-100 text-green-800',   'icon' => 'bg-green-100 text-green-600'],
        'yellow' => ['bar' => 'bg-yellow-400', 'badge' => 'bg-yellow-100 text-yellow-800', 'icon' => 'bg-yellow-100 text-yellow-600'],
        'purple' => ['bar' => 'bg-purple-500', 'badge' => 'bg-purple-100 text-purple-800', 'icon' => 'bg-purple-100 text-purple-600'],
        'red'    => ['bar' => 'bg-red-500',    'badge' => 'bg-red-100 text-red-800',       'icon' => 'bg-red-100 text-red-600'],
        'orange' => ['bar' => 'bg-orange-500', 'badge' => 'bg-orange-100 text-orange-800', 'icon' => 'bg-orange-100 text-orange-600'],
        'indigo' => ['bar' => 'bg-indigo-500', 'badge' => 'bg-indigo-100 text-indigo-800', 'icon' => 'bg-indigo-100 text-indigo-600'],
        'teal'   => ['bar' => 'bg-teal-500',   'badge' => 'bg-teal-100 text-teal-800',     'icon' => 'bg-teal-100 text-teal-600'],
        'pink'   => ['bar' => 'bg-pink-500',   'badge' => 'bg-pink-100 text-pink-800',     'icon' => 'bg-pink-100 text-pink-600'],
        'gray'   => ['bar' => 'bg-gray-400',   'badge' => 'bg-gray-100 text-gray-700',     'icon' => 'bg-gray-100 text-gray-600'],
    ];
    $tone = fn ($color) => $tones[strtolower((string) $color)] ?? $tones['gray'];
    $money = fn ($amount) => 'RM '.number_format((float) $amount, 2);

    if ($isClient) {
        $statCards = [
            ['label' => 'My Cases', 'value' => $totalCases ?? 0, 'icon' => 'folder', 'color' => 'blue', 'hint' => 'All your cases'],
            ['label' => 'Active', 'value' => $activeCases ?? 0, 'icon' => 'play_circle', 'color' => 'green', 'hint' => 'File opened / proceeding'],
            ['label' => 'Pending', 'value' => $pendingCases ?? 0, 'icon' => 'pending', 'color' => 'yellow', 'hint' => 'Consultation / quotation'],
            ['label' => 'Closed', 'value' => $closedCases ?? 0, 'icon' => 'archive', 'color' => 'gray', 'hint' => 'Closed or cancelled'],
        ];
    } else {
        $statCards = [
            ['label' => 'Total Cases', 'value' => $totalCases ?? 0, 'icon' => 'folder', 'color' => 'blue', 'hint' => '+'.($newCases ?? 0).' new in period'],
            ['label' => 'Active Cases', 'value' => $activeCases ?? 0, 'icon' => 'play_circle', 'color' => 'green', 'hint' => 'Not closed or cancelled'],
            ['label' => 'Total Clients', 'value' => $totalClients ?? 0, 'icon' => 'people', 'color' => 'purple', 'hint' => '+'.($newClients ?? 0).' new in period'],
            ['label' => 'Partners', 'value' => $totalPartners ?? 0, 'icon' => 'business', 'color' => 'orange', 'hint' => 'Registered partners'],
        ];
    }

    $quickActions = $isClient ? [] : array_values(array_filter([
        auth()->user()->can('create-cases') ? ['label' => 'New Case', 'icon' => 'create_new_folder', 'url' => route('case.create')] : null,
        auth()->user()->can('create-clients') ? ['label' => 'New Client', 'icon' => 'person_add', 'url' => route('client.create')] : null,
        auth()->user()->can('create-quotations') ? ['label' => 'New Quotation', 'icon' => 'request_quote', 'url' => route('quotation.create')] : null,
        auth()->user()->can('create-invoices') ? ['label' => 'New Invoice', 'icon' => 'receipt_long', 'url' => route('tax-invoice.create')] : null,
        auth()->user()->can('view-calendar') ? ['label' => 'Calendar', 'icon' => 'calendar_month', 'url' => route('calendar')] : null,
    ]));

    $finance = $finance ?? null;
    $checkedOutFiles = $checkedOutFiles ?? null;
    $lowerPanels = 1 + ($finance ? 1 : 0) + ($checkedOutFiles ? 1 : 0);
    $lowerGrid = [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3'][$lowerPanels];
@endphp

@section('content')
<div class="px-6 pt-6 pb-6 w-full">
    <div class="bg-white rounded shadow-md border border-gray-300">
        {{-- Header --}}
        <div class="p-6 border-b border-gray-200">
            <div class="flex flex-wrap justify-between items-start gap-4">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-blue-600">dashboard</span>
                        <h1 class="font-bold text-gray-800 text-[14px]">Overview</h1>
                    </div>
                    @if($isClient)
                        <p class="text-gray-500 mt-1 ml-8 text-[11px]">Welcome, {{ $clientName ?? auth()->user()->name }}! Here's your case summary.</p>
                    @else
                        <p class="text-gray-500 mt-1 ml-8 text-[11px]">
                            Figures marked "in period" cover <span class="font-medium text-gray-700">{{ $dateRange['label'] }}</span>
                        </p>
                    @endif
                </div>

                @unless($isClient)
                    <form action="{{ route('overview') }}" method="GET" class="flex flex-wrap items-center gap-2">
                        <select name="period" id="period" class="h-8 py-0 pl-3 pr-8 rounded-md border-gray-300 shadow-sm text-[11px] focus:border-blue-500 focus:ring-blue-500">
                            <option value="this_month" {{ request('period', 'this_month') == 'this_month' ? 'selected' : '' }}>This Month</option>
                            <option value="last_month" {{ request('period') == 'last_month' ? 'selected' : '' }}>Last Month</option>
                            <option value="last_3_months" {{ request('period') == 'last_3_months' ? 'selected' : '' }}>Last 3 Months</option>
                            <option value="last_6_months" {{ request('period') == 'last_6_months' ? 'selected' : '' }}>Last 6 Months</option>
                            <option value="this_year" {{ request('period') == 'this_year' ? 'selected' : '' }}>This Year</option>
                            <option value="custom" {{ request('period') == 'custom' ? 'selected' : '' }}>Custom Range</option>
                        </select>
                        <div id="customDateContainer" class="flex items-center gap-2 {{ request('period') == 'custom' ? '' : 'hidden' }}">
                            <label for="start_date" class="text-[11px] text-gray-600">From</label>
                            <input type="date" name="start_date" id="start_date" value="{{ request('start_date') }}" class="h-8 py-0 px-2 rounded-md border-gray-300 shadow-sm text-[11px] focus:border-blue-500 focus:ring-blue-500">
                            <label for="end_date" class="text-[11px] text-gray-600">To</label>
                            <input type="date" name="end_date" id="end_date" value="{{ request('end_date') }}" class="h-8 py-0 px-2 rounded-md border-gray-300 shadow-sm text-[11px] focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <button type="submit" class="h-8 inline-flex items-center whitespace-nowrap bg-blue-600 hover:bg-blue-700 text-white px-3 rounded-md shadow-sm text-[11px]">
                            <span class="material-icons text-sm mr-1">filter_alt</span>
                            Apply Filter
                        </button>
                    </form>
                @endunless
            </div>

            @if(count($quickActions))
                <div class="flex flex-wrap items-center gap-2 mt-4 ml-8">
                    @foreach($quickActions as $action)
                        <a href="{{ $action['url'] }}" class="h-8 inline-flex items-center whitespace-nowrap px-3 rounded-md border border-gray-300 bg-white text-gray-700 shadow-sm hover:bg-gray-50 hover:border-blue-400 hover:text-blue-700 text-[11px]">
                            <span class="material-icons text-sm mr-1">{{ $action['icon'] }}</span>
                            {{ $action['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="p-6 space-y-6">
            {{-- Case stats --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach($statCards as $card)
                    <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-4 flex items-center justify-between">
                        <div class="min-w-0">
                            <p class="text-gray-500 font-medium text-[11px]">{{ $card['label'] }}</p>
                            <p class="font-semibold text-gray-800 text-[20px] leading-7">{{ number_format($card['value']) }}</p>
                            <p class="text-gray-400 text-[11px] truncate">{{ $card['hint'] }}</p>
                        </div>
                        <div class="h-10 w-10 shrink-0 rounded-full flex items-center justify-center {{ $tone($card['color'])['icon'] }}">
                            <span class="material-icons text-[20px]">{{ $card['icon'] }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Finance --}}
            @if($finance)
                @php
                    $financeCards = [
                        ['label' => 'Invoiced', 'value' => $money($finance['invoiced']), 'hint' => 'In period', 'icon' => 'receipt_long', 'color' => 'blue'],
                        ['label' => 'Collected', 'value' => $money($finance['collected']), 'hint' => 'Receipts in period', 'icon' => 'payments', 'color' => 'green'],
                        ['label' => 'Outstanding', 'value' => $money($finance['outstanding']), 'hint' => $finance['outstandingCount'].' unpaid invoice(s)', 'icon' => 'account_balance_wallet', 'color' => 'yellow'],
                        ['label' => 'Overdue', 'value' => $money($finance['overdue']), 'hint' => $finance['overdueCount'].' past due date', 'icon' => 'warning', 'color' => $finance['overdueCount'] ? 'red' : 'gray'],
                        ['label' => 'Pending Quotations', 'value' => number_format($finance['pendingQuotations']), 'hint' => $money($finance['pendingQuotationsTotal']).' in value', 'icon' => 'request_quote', 'color' => 'purple'],
                    ];
                @endphp
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="font-semibold text-gray-800 text-[13px]">Finance</h2>
                        <a href="{{ route('tax-invoice.index') }}" class="text-blue-600 hover:underline text-[11px]">View invoices</a>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                        @foreach($financeCards as $card)
                            <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-4 flex items-center justify-between">
                                <div class="min-w-0">
                                    <p class="text-gray-500 font-medium text-[11px]">{{ $card['label'] }}</p>
                                    <p class="font-semibold text-gray-800 text-[16px] leading-7 truncate">{{ $card['value'] }}</p>
                                    <p class="text-gray-400 text-[11px] truncate">{{ $card['hint'] }}</p>
                                </div>
                                <div class="h-10 w-10 shrink-0 rounded-full flex items-center justify-center {{ $tone($card['color'])['icon'] }}">
                                    <span class="material-icons text-[20px]">{{ $card['icon'] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Workflow deadlines (SLA) --}}
            @if(!$isClient && !empty($deadlines))
                <div class="bg-white border border-gray-200 rounded-lg shadow-sm">
                    <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-3">
                        <h2 class="font-semibold text-gray-800 text-[13px]">Workflow Deadlines</h2>
                        <div class="flex items-center gap-2 text-[11px]">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full font-medium {{ $deadlines['overdue'] ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-600' }}">{{ $deadlines['overdue'] }} overdue</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full font-medium {{ $deadlines['soon'] ? 'bg-amber-100 text-amber-700' : 'bg-gray-100 text-gray-600' }}">{{ $deadlines['soon'] }} due in 7 days</span>
                        </div>
                    </div>
                    <div class="p-4">
                        @forelse($deadlines['items'] as $step)
                            @php $days = $step->daysLeft(); $late = $days < 0; @endphp
                            <a href="{{ route('case.show', $step->workflow->case_id) }}#workflow" class="flex items-center justify-between gap-3 p-3 rounded-lg hover:bg-gray-100 transition {{ $late ? 'bg-red-50' : 'bg-gray-50' }} {{ $loop->last ? '' : 'mb-2' }}">
                                <div class="flex items-center min-w-0">
                                    <span class="material-icons mr-3 {{ $late ? 'text-red-600' : 'text-amber-600' }}">{{ $late ? 'error' : 'schedule' }}</span>
                                    <div class="min-w-0">
                                        <p class="font-medium text-gray-800 text-[11px] truncate">{{ $step->title }}</p>
                                        <p class="text-gray-500 text-[11px] truncate">{{ $step->workflow->case->case_number }} - {{ $step->workflow->case->title ?? 'No Title' }}</p>
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-[11px] font-medium {{ $late ? 'text-red-700' : 'text-gray-800' }}">{{ $step->due_date->format('d M Y') }}</p>
                                    <p class="text-[11px] {{ $late ? 'text-red-600' : ($days <= 3 ? 'text-amber-600' : 'text-gray-500') }}">
                                        {{ $late ? 'Overdue '.abs($days).' day'.(abs($days) === 1 ? '' : 's') : ($days === 0 ? 'Due today' : $days.' day'.($days === 1 ? '' : 's').' left') }}
                                    </p>
                                </div>
                            </a>
                        @empty
                            <div class="text-center py-6 text-gray-500 text-[11px]">
                                <span class="material-icons text-gray-400 text-3xl">task_alt</span>
                                <p>No workflow deadlines in the next 14 days</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            @endif

            {{-- Recent cases + hearings --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white border border-gray-200 rounded-lg shadow-sm flex flex-col">
                    <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="font-semibold text-gray-800 text-[13px]">{{ $isClient ? 'My Cases' : 'Recent Cases' }}</h2>
                        @if(!$isClient && Route::has('case.index'))
                            <a href="{{ route('case.index') }}" class="text-blue-600 hover:underline text-[11px]">View all</a>
                        @endif
                    </div>
                    <div class="p-4 space-y-2 flex-1">
                        @forelse($recentCases ?? [] as $case)
                            <a href="{{ route('case.show', $case->id) }}" class="flex items-center justify-between gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition">
                                <div class="flex items-center min-w-0">
                                    <span class="material-icons text-blue-600 mr-3">description</span>
                                    <div class="min-w-0">
                                        <p class="font-medium text-gray-800 text-[11px] truncate">{{ $case->case_number }}</p>
                                        <p class="text-gray-500 text-[11px] truncate">{{ $case->sectionType->name ?? 'N/A' }} - {{ $case->title ?? 'No Title' }}</p>
                                    </div>
                                </div>
                                <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full font-medium text-[11px] {{ $tone($case->caseStatus->color ?? 'gray')['badge'] }}">
                                    {{ $case->caseStatus->name ?? 'N/A' }}
                                </span>
                            </a>
                        @empty
                            <div class="text-center py-6 text-gray-500 text-[11px]">
                                <span class="material-icons text-gray-400 text-3xl">folder_off</span>
                                <p>No cases found</p>
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg shadow-sm flex flex-col">
                    <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="font-semibold text-gray-800 text-[13px]">Upcoming Hearings</h2>
                        @if(!$isClient && auth()->user()->can('view-calendar'))
                            <a href="{{ route('calendar') }}" class="text-blue-600 hover:underline text-[11px]">Open calendar</a>
                        @endif
                    </div>
                    <div class="p-4 space-y-2 flex-1">
                        @forelse($upcomingHearings ?? [] as $hearing)
                            <div class="flex items-center justify-between gap-3 p-3 bg-gray-50 rounded-lg">
                                <div class="flex items-center min-w-0">
                                    <span class="material-icons text-red-600 mr-3">event</span>
                                    <div class="min-w-0">
                                        <p class="font-medium text-gray-800 text-[11px] truncate">{{ $hearing->case->case_number ?? ($hearing->title ?? 'N/A') }}</p>
                                        <p class="text-gray-500 text-[11px]">{{ \Carbon\Carbon::parse($hearing->start_date)->format('D, d M Y, h:i A') }}</p>
                                    </div>
                                </div>
                                <span class="shrink-0 badge {{ $hearing->status == 'confirmed' ? 'badge-info' : ($hearing->status == 'urgent' ? 'badge-danger' : 'badge-warning') }} text-[11px]">
                                    {{ ucfirst($hearing->status ?? 'Scheduled') }}
                                </span>
                            </div>
                        @empty
                            <div class="text-center py-6 text-gray-500 text-[11px]">
                                <span class="material-icons text-gray-400 text-3xl">event_busy</span>
                                <p>No upcoming hearings</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Status chart, overdue invoices, checked-out files --}}
            @unless($isClient)
                <div class="grid grid-cols-1 {{ $lowerGrid }} gap-6">
                    <div class="bg-white border border-gray-200 rounded-lg shadow-sm flex flex-col">
                        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                            <h2 class="font-semibold text-gray-800 text-[13px]">Cases by Status</h2>
                            <span class="text-gray-400 text-[11px]">{{ number_format($totalCases ?? 0) }} total</span>
                        </div>
                        <div class="p-4 space-y-3 flex-1">
                            @forelse($statusBreakdown ?? [] as $row)
                                <div class="flex items-center gap-3">
                                    <span class="w-24 shrink-0 text-gray-600 text-[11px] truncate" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                    <div class="flex-1 h-2.5 bg-gray-100 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full {{ $tone($row['color'])['bar'] }}" style="width: {{ $row['count'] ? max(2, round($row['count'] / $statusMax * 100)) : 0 }}%"></div>
                                    </div>
                                    <span class="w-8 shrink-0 text-right font-medium text-gray-700 text-[11px]">{{ $row['count'] }}</span>
                                </div>
                            @empty
                                <p class="text-center py-6 text-gray-500 text-[11px]">No case statuses set up</p>
                            @endforelse
                        </div>
                    </div>

                    @if($finance)
                        <div class="bg-white border border-gray-200 rounded-lg shadow-sm flex flex-col">
                            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                                <h2 class="font-semibold text-gray-800 text-[13px]">Overdue Invoices</h2>
                                <span class="text-gray-400 text-[11px]">{{ $finance['overdueCount'] }} overdue</span>
                            </div>
                            <div class="p-4 space-y-2 flex-1">
                                @forelse($finance['overdueInvoices'] as $invoice)
                                    <a href="{{ route('tax-invoice.show', $invoice->id) }}" class="flex items-center justify-between gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition">
                                        <div class="min-w-0">
                                            <p class="font-medium text-gray-800 text-[11px] truncate">{{ $invoice->invoice_no }} · {{ $invoice->customer_name }}</p>
                                            <p class="text-red-600 text-[11px]">Due {{ \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') }} ({{ \Carbon\Carbon::parse($invoice->due_date)->diffForHumans(null, true) }} late)</p>
                                        </div>
                                        <span class="shrink-0 font-semibold text-gray-800 text-[11px]">{{ $money($invoice->balance) }}</span>
                                    </a>
                                @empty
                                    <div class="text-center py-6 text-gray-500 text-[11px]">
                                        <span class="material-icons text-green-500 text-3xl">task_alt</span>
                                        <p>No overdue invoices</p>
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    @endif

                    @if($checkedOutFiles)
                        <div class="bg-white border border-gray-200 rounded-lg shadow-sm flex flex-col">
                            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                                <h2 class="font-semibold text-gray-800 text-[13px]">Files Checked Out</h2>
                                <a href="{{ route('file-management.index') }}" class="text-blue-600 hover:underline text-[11px]">
                                    {{ $checkedOutFiles['count'] }} out{{ $checkedOutFiles['overdue'] ? ', '.$checkedOutFiles['overdue'].' late' : '' }}
                                </a>
                            </div>
                            <div class="p-4 space-y-2 flex-1">
                                @forelse($checkedOutFiles['items'] as $file)
                                    <div class="flex items-center justify-between gap-3 p-3 bg-gray-50 rounded-lg">
                                        <div class="min-w-0">
                                            <p class="font-medium text-gray-800 text-[11px] truncate">{{ $file->file_name }}</p>
                                            <p class="text-gray-500 text-[11px] truncate">{{ $file->case_ref ?: 'No case' }} · {{ $file->taken_by ?: 'Unknown' }}</p>
                                        </div>
                                        @if($file->is_overdue)
                                            <span class="shrink-0 badge badge-danger text-[11px]">Late since {{ \Carbon\Carbon::parse($file->expected_return)->format('d M') }}</span>
                                        @elseif($file->expected_return)
                                            <span class="shrink-0 badge badge-warning text-[11px]">Due {{ \Carbon\Carbon::parse($file->expected_return)->format('d M') }}</span>
                                        @else
                                            <span class="shrink-0 badge badge-info text-[11px]">No return date</span>
                                        @endif
                                    </div>
                                @empty
                                    <div class="text-center py-6 text-gray-500 text-[11px]">
                                        <span class="material-icons text-green-500 text-3xl">inventory_2</span>
                                        <p>All files are in</p>
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    @endif
                </div>
            @endunless
        </div>
    </div>
</div>

@unless($isClient)
<script>
document.getElementById('period').addEventListener('change', function () {
    document.getElementById('customDateContainer').classList.toggle('hidden', this.value !== 'custom');
});
</script>
@endunless
@endsection
