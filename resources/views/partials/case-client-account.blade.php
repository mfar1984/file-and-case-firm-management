{{-- Client (trust) account summary for a case. Expects $case. --}}
@can('view-accounting')
@php
    $caTxns = \App\Models\ClientAccountTransaction::forFirm($case->firm_id)->where('case_id', $case->id)
        ->orderByDesc('txn_date')->orderByDesc('id')->get();
    $caBalance = \App\Models\ClientAccountTransaction::balanceForCase($case->id);
    $caActive = $caTxns->whereNull('voided_at');
    $caIn = $caActive->filter->isCredit()->sum('amount');
    $caOut = $caActive->reject->isCredit()->sum('amount');
@endphp
<div id="client-account" class="mt-6 pt-4 border-t border-gray-200 scroll-mt-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-xs font-semibold text-gray-800 flex items-center">
            <span class="material-icons text-emerald-600 text-base mr-2">account_balance_wallet</span>
            Client Account (Trust)
        </h3>
        <a href="{{ route('client-account.ledger', $case->id) }}" class="bg-white border border-gray-300 text-gray-700 px-3 py-1 text-[11px] font-medium hover:bg-gray-50" style="border-radius: 2px !important;">
            {{ auth()->user()->can('create-receipts') ? 'Open ledger / record entry' : 'Open ledger' }}
        </a>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-3">
        <div class="bg-white border border-gray-200 px-3 py-2" style="border-radius: 2px">
            <div class="text-[10px] text-gray-500">Total received</div>
            <div class="text-xs font-medium text-gray-900">RM {{ number_format($caIn, 2) }}</div>
        </div>
        <div class="bg-white border border-gray-200 px-3 py-2" style="border-radius: 2px">
            <div class="text-[10px] text-gray-500">Total paid out / transferred</div>
            <div class="text-xs font-medium text-gray-900">RM {{ number_format($caOut, 2) }}</div>
        </div>
        <div class="bg-white border {{ $caBalance > 0 ? 'border-emerald-300' : 'border-gray-200' }} px-3 py-2" style="border-radius: 2px">
            <div class="text-[10px] text-gray-500">Balance held for client</div>
            <div class="text-xs font-bold {{ $caBalance > 0 ? 'text-emerald-700' : 'text-gray-700' }}">RM {{ number_format($caBalance, 2) }}</div>
        </div>
    </div>
    @if($caTxns->isNotEmpty())
        <div class="bg-white border border-gray-200 rounded-sm overflow-x-auto">
            <table class="min-w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-2 text-left text-[10px] text-gray-600">Date</th>
                        <th class="px-3 py-2 text-left text-[10px] text-gray-600">Type</th>
                        <th class="px-3 py-2 text-left text-[10px] text-gray-600">Description</th>
                        <th class="px-3 py-2 text-right text-[10px] text-gray-600">Amount (RM)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($caTxns->take(5) as $t)
                        <tr class="{{ $t->isVoid() ? 'text-gray-400 line-through' : '' }}">
                            <td class="px-3 py-2 text-[11px]">{{ $t->txn_date->format('d/m/Y') }}</td>
                            <td class="px-3 py-2 text-[11px]">{{ $t->typeLabel() }}</td>
                            <td class="px-3 py-2 text-[11px]">{{ $t->description }}</td>
                            <td class="px-3 py-2 text-[11px] text-right {{ $t->isCredit() ? 'text-emerald-700' : 'text-red-700' }}">{{ $t->isCredit() ? '+' : '-' }}{{ number_format($t->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($caTxns->count() > 5)<p class="text-[10px] text-gray-500 mt-1">Showing the latest 5 of {{ $caTxns->count() }} entries.</p>@endif
    @else
        <p class="text-[11px] text-gray-500">No client account entries for this case.</p>
    @endif
</div>
@endcan
