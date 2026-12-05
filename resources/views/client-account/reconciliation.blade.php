@extends('layouts.app')

@section('breadcrumb')
    Accounting > Client Account > Reconciliation > {{ $rec->period_end->format('M Y') }}
@endsection

@section('content')
@php
    $canPrepare = auth()->user()->can('reconcile-client-account') && ! $rec->isSignedOff();
    $canApprove = auth()->user()->can('approve-reconciliation');
    $rm = fn ($v) => number_format((float) $v, 2);
    $ok = fn ($v) => abs((float) $v) < 0.005;
    $end = $rec->period_end;
@endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full" x-data="{ modal: null }" @keydown.escape.window="modal = null">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200 flex flex-col md:flex-row md:justify-between md:items-start gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="material-icons text-blue-600">fact_check</span>
                    <h1 class="text-lg md:text-xl font-bold text-gray-800">Reconciliation: {{ $end->format('F Y') }}</h1>
                    @if($rec->isSignedOff())
                        <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-sm bg-emerald-100 text-emerald-700"><span class="material-icons text-xs mr-0.5">lock</span>Signed off</span>
                    @else
                        <span class="inline-block px-2 py-0.5 text-[11px] font-semibold rounded-sm bg-amber-100 text-amber-700">Draft</span>
                    @endif
                </div>
                <p class="text-xs text-gray-600 mt-1 ml-8">{{ $rec->bankAccount->label() }} · as at {{ $end->format('d/m/Y') }}
                    · prepared by {{ $rec->preparedBy->name ?? '-' }}
                    @if($rec->isSignedOff()) · signed off by {{ $rec->signedOffBy->name ?? '-' }} on {{ $rec->signed_off_at?->format('d/m/Y H:i') }}@endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('client-account.reconciliations.index') }}" class="btn btn-secondary">All Reconciliations</a>
                <a href="{{ route('client-account.reconciliations.pdf', $rec->id) }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">picture_as_pdf</span>PDF</a>
                @if($canApprove && ! $rec->isSignedOff())
                    <form method="POST" action="{{ route('client-account.reconciliations.sign-off', $rec->id) }}" data-confirm="Sign off the {{ $end->format('F Y') }} reconciliation? Client account entries of this bank account dated up to {{ $end->format('d/m/Y') }} will be locked.">
                        @csrf
                        <button type="submit" class="btn btn-primary" @disabled($problems)><span class="material-icons text-xs mr-1">verified</span>Sign Off</button>
                    </form>
                @endif
                @if($canApprove && $rec->isSignedOff() && $isLatestSigned)
                    <button type="button" class="btn btn-secondary" @click="modal = 'reopen'"><span class="material-icons text-xs mr-1">lock_open</span>Reopen</button>
                @endif
                @if($canPrepare)
                    <form method="POST" action="{{ route('client-account.reconciliations.destroy', $rec->id) }}" data-confirm="Delete this draft reconciliation? Entries ticked as on the statement stay ticked.">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-secondary" title="Delete draft"><span class="material-icons text-xs">delete</span></button>
                    </form>
                @endif
            </div>
        </div>

        <div class="p-4 md:p-6 space-y-5">
            {{-- Summary --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="border border-gray-200 rounded-sm">
                    <div class="px-3 py-2 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-700">1. Bank statement to cash book</div>
                    <table class="w-full text-xs">
                        <tr><td class="px-3 py-1.5">Balance per bank statement</td><td class="px-3 py-1.5 text-right">{{ $rm($f['statement']) }}</td></tr>
                        <tr><td class="px-3 py-1.5">Add: deposits not yet on the statement ({{ $f['uncleared_deposits']->count() }})</td><td class="px-3 py-1.5 text-right">{{ $rm($f['uncleared_deposits_total']) }}</td></tr>
                        <tr><td class="px-3 py-1.5">Less: payments not yet presented ({{ $f['unpresented_payments']->count() }})</td><td class="px-3 py-1.5 text-right">({{ $rm($f['unpresented_payments_total']) }})</td></tr>
                        <tr class="font-semibold border-t border-gray-200"><td class="px-3 py-1.5">Adjusted bank balance</td><td class="px-3 py-1.5 text-right">{{ $rm($f['adjusted_bank']) }}</td></tr>
                        <tr class="font-semibold"><td class="px-3 py-1.5">Balance per cash book</td><td class="px-3 py-1.5 text-right">{{ $rm($f['cash_book']) }}</td></tr>
                        <tr class="{{ $ok($f['bank_difference']) ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700' }} font-semibold"><td class="px-3 py-1.5">Difference</td><td class="px-3 py-1.5 text-right">{{ $rm($f['bank_difference']) }}</td></tr>
                    </table>
                </div>
                <div class="border border-gray-200 rounded-sm">
                    <div class="px-3 py-2 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-700">2. Cash book to client ledgers</div>
                    <table class="w-full text-xs">
                        <tr><td class="px-3 py-1.5">Cash book, this account</td><td class="px-3 py-1.5 text-right">{{ $rm($f['cash_book']) }}</td></tr>
                        @if($f['other_client_banks'])
                            <tr><td class="px-3 py-1.5">Cash books, all {{ $f['other_client_banks'] + 1 }} client bank accounts</td><td class="px-3 py-1.5 text-right">{{ $rm($f['all_client_cash_books']) }}</td></tr>
                        @endif
                        <tr><td class="px-3 py-1.5">Total of client ledger balances ({{ $f['case_balances']->filter(fn ($b) => abs($b->balance) >= 0.005)->count() }} cases)</td><td class="px-3 py-1.5 text-right">{{ $rm($f['ledger_total']) }}</td></tr>
                        <tr class="{{ $ok($f['ledger_difference']) ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700' }} font-semibold"><td class="px-3 py-1.5">Difference</td><td class="px-3 py-1.5 text-right">{{ $rm($f['ledger_difference']) }}</td></tr>
                    </table>
                    @if($f['debit_balances']->isNotEmpty())
                        <div class="px-3 py-2 text-[11px] text-red-700 border-t border-gray-200">
                            Debit (overdrawn) client balances:
                            @foreach($f['debit_balances'] as $d)<a href="{{ route('client-account.ledger', $d->case_id) }}" class="underline">{{ $d->case->case_number ?? $d->case_id }}</a> (RM {{ $rm($d->balance) }})@if(! $loop->last), @endif @endforeach
                        </div>
                    @endif
                </div>
            </div>

            @if($rec->isSignedOff())
                <p class="text-[11px] text-gray-500">Figures when signed off: cash book RM {{ $rm($rec->cash_book_balance) }}, ledger total RM {{ $rm($rec->ledger_total) }}. Entries of this bank account dated up to {{ $end->format('d/m/Y') }} are locked.</p>
            @elseif($problems)
                <div class="p-3 bg-amber-50 border border-amber-200 text-xs text-amber-800" style="border-radius: 2px">
                    <div class="font-semibold mb-1">Not ready to sign off</div>
                    <ul class="list-disc ml-5 space-y-0.5">@foreach($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
                </div>
            @else
                <div class="p-3 bg-emerald-50 border border-emerald-200 text-xs text-emerald-800" style="border-radius: 2px">Everything agrees. {{ $canApprove ? 'You can sign it off.' : 'A partner can now sign it off.' }}</div>
            @endif

            @if($f['unassigned']->isNotEmpty() && $canPrepare)
                <div class="p-3 bg-amber-50 border border-amber-200 text-xs text-amber-800 flex flex-wrap items-center gap-3" style="border-radius: 2px">
                    <span>{{ $f['unassigned']->count() }} entr{{ $f['unassigned']->count() === 1 ? 'y' : 'ies' }} up to {{ $end->format('d/m/Y') }} (RM {{ $rm($f['unassigned']->sum(fn ($t) => $t->signedAmount())) }} net) have no bank account.</span>
                    <form method="POST" action="{{ route('client-account.reconciliations.assign', $rec->id) }}" data-confirm="Record these entries as going through {{ $rec->bankAccount->name }}?">
                        @csrf
                        <button type="submit" class="btn btn-secondary">Put on this bank account</button>
                    </form>
                </div>
            @endif

            {{-- Statement checklist --}}
            @if($canPrepare)
                <form method="POST" action="{{ route('client-account.reconciliations.update', $rec->id) }}" class="border border-gray-200 rounded-sm">
                    @csrf @method('PUT')
                    <input type="hidden" name="row_count" value="{{ $checklist->count() }}">
                    <div class="px-3 py-2 bg-gray-50 border-b border-gray-200 flex flex-wrap items-end gap-4">
                        <div>
                            <label class="block text-[11px] font-medium text-gray-700 mb-1">Statement closing balance (RM)</label>
                            <input type="number" name="statement_balance" step="0.01" required value="{{ old('statement_balance', $rec->statement_balance) }}" class="px-3 py-1.5 border border-gray-300 rounded-sm text-xs w-44">
                        </div>
                        <div class="flex-1 min-w-[16rem]">
                            <label class="block text-[11px] font-medium text-gray-700 mb-1">Notes</label>
                            <input type="text" name="notes" maxlength="2000" value="{{ old('notes', $rec->notes) }}" class="w-full px-3 py-1.5 border border-gray-300 rounded-sm text-xs" placeholder="e.g. bank charges to be reimbursed from office account">
                        </div>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                    <div class="px-3 py-2 text-[11px] text-gray-600">Tick each entry that appears on the bank statement up to {{ $end->format('d/m/Y') }}, with the date it appears there. Unticked entries are the items not yet on the statement.</div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs">
                            <thead>
                                <tr class="bg-primary-light text-white uppercase text-[11px]">
                                    <th class="py-2 px-3 text-center">On statement</th>
                                    <th class="py-2 px-3 text-left">Date</th>
                                    <th class="py-2 px-3 text-left">Case</th>
                                    <th class="py-2 px-3 text-left">Details</th>
                                    <th class="py-2 px-3 text-right">In (RM)</th>
                                    <th class="py-2 px-3 text-right">Out (RM)</th>
                                    <th class="py-2 px-3 text-left">Statement date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse($checklist as $t)
                                    @php
                                        $onThis = $t->cleared_date && $t->cleared_date->lte($end);
                                        $laterStatement = $t->cleared_date && ! $onThis;
                                        $defaultDate = $onThis ? $t->cleared_date : $end->copy()->min(today())->max($t->txn_date);
                                    @endphp
                                    <tr x-data="{ on: {{ $onThis ? 'true' : 'false' }} }" :class="on ? 'bg-emerald-50/50' : ''">
                                        <td class="py-1.5 px-3 text-center">
                                            {{-- Exactly one rows[id] is sent: the date when ticked, else empty (an entry on a later statement keeps that date). --}}
                                            <input type="hidden" name="rows[{{ $t->id }}]" value="" :disabled="on" @disabled($onThis)>
                                            <input type="checkbox" x-model="on" class="rounded-sm border-gray-300" aria-label="On statement">
                                        </td>
                                        <td class="py-1.5 px-3 whitespace-nowrap">{{ $t->txn_date->format('d/m/Y') }}</td>
                                        <td class="py-1.5 px-3"><a href="{{ route('client-account.ledger', $t->case_id) }}" class="text-blue-700 hover:underline">{{ $t->courtCase->case_number ?? $t->case_id }}</a></td>
                                        <td class="py-1.5 px-3">{{ $t->typeLabel() }}: {{ $t->description }}@if($t->reference) <span class="text-gray-500">· Ref {{ $t->reference }}</span>@endif
                                            @if($t->cleared_date && ! $onThis)<span class="block text-[10px] text-gray-500">On a later statement ({{ $t->cleared_date->format('d/m/Y') }})</span>@endif
                                        </td>
                                        <td class="py-1.5 px-3 text-right">{{ $t->isCredit() ? $rm($t->amount) : '' }}</td>
                                        <td class="py-1.5 px-3 text-right">{{ ! $t->isCredit() ? $rm($t->amount) : '' }}</td>
                                        <td class="py-1.5 px-3">
                                            <input type="date" name="rows[{{ $t->id }}]" x-show="on" :disabled="! on" :required="on" @disabled(! $onThis) min="{{ $t->txn_date->toDateString() }}" max="{{ now()->toDateString() }}"
                                                   value="{{ $defaultDate->toDateString() }}" class="px-2 py-1 border border-gray-300 rounded-sm text-xs">
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="py-6 text-center text-gray-500">No entries through this bank account up to {{ $end->format('d/m/Y') }}.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($checklist->isNotEmpty())
                        <div class="px-3 py-2 border-t border-gray-200 flex justify-end"><button type="submit" class="btn btn-primary">Save</button></div>
                    @endif
                </form>
            @else
                {{-- Read-only lists of the items not yet on the statement --}}
                @foreach(['Deposits not yet on the statement' => $f['uncleared_deposits'], 'Payments not yet presented' => $f['unpresented_payments']] as $title => $items)
                    <div class="border border-gray-200 rounded-sm">
                        <div class="px-3 py-2 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-700">{{ $title }}</div>
                        <table class="w-full text-xs">
                            @forelse($items as $t)
                                <tr class="border-b border-gray-100">
                                    <td class="px-3 py-1.5 whitespace-nowrap">{{ $t->txn_date->format('d/m/Y') }}</td>
                                    <td class="px-3 py-1.5">{{ $t->courtCase->case_number ?? $t->case_id }}</td>
                                    <td class="px-3 py-1.5">{{ $t->description }}@if($t->reference) · Ref {{ $t->reference }}@endif</td>
                                    <td class="px-3 py-1.5 text-right">{{ $rm($t->amount) }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-2 text-gray-500">None.</td></tr>
                            @endforelse
                        </table>
                    </div>
                @endforeach
            @endif
            @if($rec->notes && ! $canPrepare)<p class="text-xs text-gray-700"><span class="font-medium">Notes:</span> {{ $rec->notes }}</p>@endif
        </div>
    </div>

    @if($canApprove && $rec->isSignedOff() && $isLatestSigned)
        <div class="modal-overlay" x-show="modal === 'reopen'" x-cloak @click.self="modal = null">
            <form method="POST" action="{{ route('client-account.reconciliations.reopen', $rec->id) }}" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">lock_open</span>Reopen reconciliation</h3>
                    <button type="button" class="modal-close" @click="modal = null" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-600 mb-3">Entries dated up to {{ $end->format('d/m/Y') }} will be unlocked until it is signed off again. The reason is kept in the activity log.</p>
                <label class="block text-xs font-medium text-gray-700 mb-1">Reason *</label>
                <input type="text" name="reason" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="modal = null">Cancel</button>
                    <button type="submit" class="btn btn-primary">Reopen</button>
                </div>
            </form>
        </div>
    @endif
</div>
@endsection
