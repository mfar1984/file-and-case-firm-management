@extends('layouts.app')

@section('breadcrumb')
    Accounting > Client Account > Reconciliations
@endsection

@section('content')
@php $canPrepare = auth()->user()->can('reconcile-client-account'); @endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full" x-data="{ modal: {{ $errors->any() ? "'new'" : 'null' }} }" @keydown.escape.window="modal = null">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200 flex flex-col md:flex-row md:justify-between md:items-start gap-4">
            <div>
                <div class="flex items-center">
                    <span class="material-icons mr-2 text-blue-600">fact_check</span>
                    <h1 class="text-lg md:text-xl font-bold text-gray-800">Client Account Reconciliation</h1>
                </div>
                <p class="text-xs text-gray-500 mt-1 ml-8">Each month, for each client bank account: bank statement balance ± items not yet on the statement = cash book balance = total of client ledger balances. A partner signs it off, which locks the month.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('client-account.balances') }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">list_alt</span>Ledger Balances</a>
                @if($canPrepare)
                    <a href="{{ route('bank-accounts.index') }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">account_balance</span>Bank Accounts</a>
                    @if($banks->where('is_active', true)->isNotEmpty())
                        <button type="button" class="btn btn-primary" @click="modal = 'new'"><span class="material-icons text-xs mr-1">add</span>New Reconciliation</button>
                    @endif
                @endif
            </div>
        </div>

        @if($banks->isEmpty())
            <div class="m-4 md:m-6 p-3 bg-amber-50 border border-amber-200 text-xs text-amber-800" style="border-radius: 2px">
                No client bank account yet. @if($canPrepare)<a href="{{ route('bank-accounts.index') }}" class="underline font-medium">Add the firm's client account</a> first.@else Ask the accounts staff to add one.@endif
            </div>
        @endif
        @if($unassigned)
            <div class="m-4 md:m-6 p-3 bg-amber-50 border border-amber-200 text-xs text-amber-800" style="border-radius: 2px">
                {{ $unassigned }} client account entr{{ $unassigned === 1 ? 'y has' : 'ies have' }} no bank account. Open a reconciliation and use <span class="font-medium">Put on this bank account</span>.
            </div>
        @endif

        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-4 text-left">Month</th>
                        <th class="py-3 px-4 text-left">Bank Account</th>
                        <th class="py-3 px-4 text-right">Statement (RM)</th>
                        <th class="py-3 px-4 text-right">Cash Book (RM)</th>
                        <th class="py-3 px-4 text-left">Status</th>
                        <th class="py-3 px-4 text-left">Prepared / Signed off</th>
                        <th class="py-3 px-4 text-center">Open</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($reconciliations as $r)
                        <tr class="hover:bg-gray-50">
                            <td class="py-2 px-4 text-xs font-medium">{{ $r->period_end->format('M Y') }}</td>
                            <td class="py-2 px-4 text-xs">{{ $r->bankAccount->label() }}</td>
                            <td class="py-2 px-4 text-xs text-right">{{ number_format((float) $r->statement_balance, 2) }}</td>
                            <td class="py-2 px-4 text-xs text-right">{{ $r->cash_book_balance !== null ? number_format((float) $r->cash_book_balance, 2) : '-' }}</td>
                            <td class="py-2 px-4 text-xs">
                                @if($r->isSignedOff())
                                    <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-semibold rounded-sm bg-emerald-100 text-emerald-700"><span class="material-icons text-[11px] mr-0.5">lock</span>Signed off</span>
                                @else
                                    <span class="inline-block px-1.5 py-0.5 text-[10px] font-semibold rounded-sm bg-amber-100 text-amber-700">Draft</span>
                                @endif
                            </td>
                            <td class="py-2 px-4 text-[11px] text-gray-600">
                                {{ $r->preparedBy->name ?? '-' }}
                                @if($r->isSignedOff())<span class="block">{{ $r->signedOffBy->name ?? '-' }}, {{ $r->signed_off_at?->format('d/m/Y') }}</span>@endif
                            </td>
                            <td class="py-2 px-4 text-center">
                                <a href="{{ route('client-account.reconciliations.show', $r->id) }}" class="inline-flex p-1 bg-blue-50 hover:bg-blue-100 border border-blue-100" style="border-radius: 2px !important;" title="Open"><span class="material-icons text-blue-600 text-xs">open_in_new</span></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-xs text-gray-500">No reconciliations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="mt-3">{{ $reconciliations->links() }}</div>
        </div>
    </div>

    @if($canPrepare && $banks->where('is_active', true)->isNotEmpty())
        <div class="modal-overlay" x-show="modal === 'new'" x-cloak @click.self="modal = null">
            <form method="POST" action="{{ route('client-account.reconciliations.store') }}" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">fact_check</span>New reconciliation</h3>
                    <button type="button" class="modal-close" @click="modal = null" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Client bank account *</label>
                        <select name="bank_account_id" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                            @foreach($banks->where('is_active', true) as $b)<option value="{{ $b->id }}" @selected((string) old('bank_account_id') === (string) $b->id)>{{ $b->label() }}</option>@endforeach
                        </select>
                        @error('bank_account_id')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Statement month *</label>
                            <input type="month" name="month" required value="{{ old('month', $suggestedMonth) }}" max="{{ now()->format('Y-m') }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                            @error('month')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Statement closing balance (RM) *</label>
                            <input type="number" name="statement_balance" required step="0.01" value="{{ old('statement_balance') }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                            @error('statement_balance')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <p class="text-[11px] text-gray-500">The balance at the end of the month, as printed on the bank statement.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="modal = null">Cancel</button>
                    <button type="submit" class="btn btn-primary">Start</button>
                </div>
            </form>
        </div>
    @endif
</div>
@endsection
