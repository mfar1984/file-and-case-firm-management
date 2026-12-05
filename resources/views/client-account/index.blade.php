@extends('layouts.app')

@section('breadcrumb')
    Accounting > Client Account
@endsection

@section('content')
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:justify-between md:items-start gap-4">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-blue-600">account_balance_wallet</span>
                        <h1 class="text-lg md:text-xl font-bold text-gray-800">Client Account</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">Money held in trust for clients, per case (Solicitors' Accounts Rules). Record entries from the case ledger. These entries are kept apart from the office general ledger.</p>
                </div>
                <div class="flex flex-col items-end gap-2">
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('client-account.balances') }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">list_alt</span>Ledger Balances</a>
                    <a href="{{ route('client-account.reconciliations.index') }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">fact_check</span>Reconciliation</a>
                    @if(\App\Helpers\PermissionHelper::hasPermission('reconcile-client-account'))
                    <a href="{{ route('bank-accounts.index') }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">account_balance</span>Bank Accounts</a>
                    @endif
                </div>
                <form method="GET" class="flex items-center gap-2">
                    <input type="text" name="q" value="{{ $search }}" placeholder="Search case no. or title" class="px-3 py-2 border border-gray-300 rounded-sm text-xs w-56 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @if($showZero)<input type="hidden" name="all" value="1">@endif
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-sm text-xs font-medium flex items-center"><span class="material-icons text-xs mr-1">search</span>Search</button>
                </form>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-4 mt-4 ml-8">
                <div class="px-4 py-2 bg-emerald-50 border border-emerald-200" style="border-radius: 2px">
                    <div class="text-[11px] text-emerald-700">Total held for clients</div>
                    <div class="text-base font-bold text-emerald-800">RM {{ number_format($totalHeld, 2) }}</div>
                </div>
                <div class="flex gap-2 text-xs">
                    <a href="{{ route('client-account.index', ['q' => $search ?: null]) }}" class="px-3 py-1 rounded-full border {{ ! $showZero ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">With balance</a>
                    <a href="{{ route('client-account.index', ['q' => $search ?: null, 'all' => 1]) }}" class="px-3 py-1 rounded-full border {{ $showZero ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">All cases with entries</a>
                </div>
            </div>
        </div>

        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-4 text-left">Case</th>
                        <th class="py-3 px-4 text-left">Entries</th>
                        <th class="py-3 px-4 text-left">Last Entry</th>
                        <th class="py-3 px-4 text-right">Balance (RM)</th>
                        <th class="py-3 px-4 text-center">Ledger</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($cases as $case)
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 text-xs">
                                <a href="{{ route('case.show', $case->id) }}" class="font-medium text-blue-700 hover:underline">{{ $case->case_number }}</a>
                                <div class="text-[11px] text-gray-500 truncate max-w-xs">{{ $case->title }}</div>
                            </td>
                            <td class="py-3 px-4 text-xs">{{ $case->txn_count }}</td>
                            <td class="py-3 px-4 text-xs">{{ \Carbon\Carbon::parse($case->last_txn)->format('d M Y') }}</td>
                            <td class="py-3 px-4 text-xs text-right font-medium {{ $case->balance > 0 ? 'text-emerald-700' : 'text-gray-500' }}">{{ number_format($case->balance, 2) }}</td>
                            <td class="py-3 px-4 text-center">
                                <a href="{{ route('client-account.ledger', $case->id) }}" class="inline-flex p-1 bg-blue-50 hover:bg-blue-100 border border-blue-100" title="Open ledger" style="border-radius: 2px !important;"><span class="material-icons text-blue-600 text-xs">menu_book</span></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-xs text-gray-500">No client account balances. Open a case and record a deposit from its Client Account card.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
