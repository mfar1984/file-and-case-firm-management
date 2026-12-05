@extends('layouts.app')

@section('breadcrumb')
    Accounting > Client Account > Ledger Balances
@endsection

@section('content')
@php
    $filters = ['balance' => 'With balance', 'debit' => 'Debit (overdrawn)', 'dormant' => 'Dormant', 'all' => 'All cases with entries'];
    $query = fn (array $extra = []) => array_merge(['as_at' => $asAt->toDateString(), 'dormant_months' => $dormantMonths, 'filter' => $filter], $extra);
@endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:justify-between md:items-start gap-4">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-blue-600">list_alt</span>
                        <h1 class="text-lg md:text-xl font-bold text-gray-800">Client Ledger Balances</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">The balance held for each case on a date. Debit balances (a case overdrawn) and dormant balances (money held with no movement) need attention.</p>
                </div>
                <div class="flex gap-2">
                    <a href="{{ route('client-account.balances.pdf', $query()) }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">picture_as_pdf</span>PDF</a>
                    <a href="{{ route('client-account.reconciliations.index') }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">fact_check</span>Reconciliations</a>
                </div>
            </div>
            <form method="GET" class="flex flex-wrap items-end gap-3 mt-4 ml-8">
                <div>
                    <label class="block text-[11px] text-gray-600 mb-1">As at</label>
                    <input type="date" name="as_at" value="{{ $asAt->toDateString() }}" max="{{ now()->toDateString() }}" class="px-3 py-2 border border-gray-300 rounded-sm text-xs">
                </div>
                <div>
                    <label class="block text-[11px] text-gray-600 mb-1">Dormant after (months)</label>
                    <input type="number" name="dormant_months" min="1" max="120" value="{{ $dormantMonths }}" class="px-3 py-2 border border-gray-300 rounded-sm text-xs w-24">
                </div>
                <input type="hidden" name="filter" value="{{ $filter }}">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-sm text-xs font-medium">Show</button>
            </form>
            <div class="flex flex-wrap items-center gap-4 mt-4 ml-8">
                <div class="px-4 py-2 bg-emerald-50 border border-emerald-200" style="border-radius: 2px">
                    <div class="text-[11px] text-emerald-700">Total shown, as at {{ $asAt->format('d/m/Y') }}</div>
                    <div class="text-base font-bold text-emerald-800">RM {{ number_format($total, 2) }}</div>
                </div>
                <div class="flex flex-wrap gap-2 text-xs">
                    @foreach($filters as $key => $label)
                        <a href="{{ route('client-account.balances', $query(['filter' => $key])) }}"
                           class="px-3 py-1 rounded-full border {{ $filter === $key ? 'bg-blue-600 border-blue-600 text-white' : (($key === 'debit' || $key === 'dormant') && $counts[$key] ? 'border-red-300 text-red-700 hover:bg-red-50' : 'border-gray-300 text-gray-700 hover:bg-gray-50') }}">
                            {{ $label }} ({{ $counts[$key] }})
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-4 text-left">Case</th>
                        <th class="py-3 px-4 text-left">Client</th>
                        <th class="py-3 px-4 text-left">Last Entry</th>
                        <th class="py-3 px-4 text-right">Balance (RM)</th>
                        <th class="py-3 px-4 text-left">Note</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                        <tr class="hover:bg-gray-50">
                            <td class="py-2 px-4 text-xs">
                                <a href="{{ route('client-account.ledger', $r->case_id) }}" class="font-medium text-blue-700 hover:underline">{{ $r->case->case_number ?? ('#' . $r->case_id) }}</a>
                                <div class="text-[11px] text-gray-500 truncate max-w-xs">{{ $r->case->title ?? '' }}</div>
                            </td>
                            <td class="py-2 px-4 text-xs">{{ $r->client_name ?? '-' }}</td>
                            <td class="py-2 px-4 text-xs">{{ $r->last_txn?->format('d/m/Y') }}</td>
                            <td class="py-2 px-4 text-xs text-right font-medium {{ $r->debit ? 'text-red-700' : ($r->balance > 0 ? 'text-emerald-700' : 'text-gray-500') }}">{{ number_format($r->balance, 2) }}</td>
                            <td class="py-2 px-4 text-xs">
                                @if($r->debit)<span class="inline-block px-1.5 py-0.5 text-[10px] font-semibold rounded-sm bg-red-100 text-red-700">Debit balance</span>@endif
                                @if($r->dormant)<span class="inline-block px-1.5 py-0.5 text-[10px] font-semibold rounded-sm bg-amber-100 text-amber-700">Dormant</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-xs text-gray-500">Nothing to show.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="text-[11px] text-gray-500 mt-3">Dormant: money still held with no entry in the last {{ $dormantMonths }} months. Return it to the client, or follow the firm's procedure for unclaimed client money.</p>
        </div>
    </div>
</div>
@endsection
