@extends('layouts.app')

@section('breadcrumb')
    Accounting > Client Account > {{ $case->case_number }}
@endsection

@section('content')
@php
    $types = \App\Models\ClientAccountTransaction::TYPES;
    $methods = \App\Models\ClientAccountTransaction::METHODS;
    $canAdd = auth()->user()->can('create-receipts');
    $canVoid = auth()->user()->can('delete-receipts');
    $lockFor = fn ($t) => $t->bank_account_id ? ($lockDates[$t->bank_account_id] ?? null) : $maxLock;
@endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full"
     x-data="{ modal: {{ $errors->any() && old('type') ? "'add'" : 'null' }}, type: @js(old('type', 'deposit')), voidTxn: {}, close() { this.modal = null } }"
     @keydown.escape.window="close()">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:justify-between md:items-start gap-4">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons mr-2 text-blue-600">menu_book</span>
                        <h1 class="text-lg md:text-xl font-bold text-gray-800">Client Account Ledger</h1>
                    </div>
                    <p class="text-xs text-gray-600 mt-1 ml-8">
                        <a href="{{ route('case.show', $case->id) }}" class="text-blue-700 hover:underline font-medium">{{ $case->case_number }}</a>
                        @if($case->title) &middot; {{ $case->title }}@endif
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <div class="px-4 py-2 {{ $balance > 0 ? 'bg-emerald-50 border-emerald-200' : 'bg-gray-50 border-gray-200' }} border" style="border-radius: 2px">
                        <div class="text-[11px] text-gray-600">Balance held</div>
                        <div class="text-base font-bold {{ $balance > 0 ? 'text-emerald-800' : 'text-gray-700' }}">RM {{ number_format($balance, 2) }}</div>
                    </div>
                    @if($canAdd)
                        <button type="button" @click="modal = 'add'" class="btn btn-primary"><span class="material-icons text-xs mr-1">add</span>New Entry</button>
                    @endif
                    <a href="{{ route('client-account.index') }}" class="btn btn-secondary">All Balances</a>
                </div>
            </div>
        </div>

        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-3 text-left">Date</th>
                        <th class="py-3 px-3 text-left">Type</th>
                        <th class="py-3 px-3 text-left">Details</th>
                        <th class="py-3 px-3 text-right">In (RM)</th>
                        <th class="py-3 px-3 text-right">Out (RM)</th>
                        <th class="py-3 px-3 text-right">Balance (RM)</th>
                        @if($canVoid)<th class="py-3 px-3 text-center">Action</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($transactions as $t)
                        <tr class="{{ $t->isVoid() ? 'bg-gray-50 text-gray-400' : 'hover:bg-gray-50' }}">
                            <td class="py-2 px-3 text-xs whitespace-nowrap">{{ $t->txn_date->format('d/m/Y') }}</td>
                            <td class="py-2 px-3 text-xs">
                                {{ $t->typeLabel() }}
                                @if($t->isVoid())<span class="ml-1 inline-block px-1.5 py-0.5 bg-red-100 text-red-700 text-[10px]" style="border-radius: 2px">VOID</span>@endif
                            </td>
                            <td class="py-2 px-3 text-xs {{ $t->isVoid() ? 'line-through' : '' }}">
                                {{ $t->description }}
                                <div class="text-[10px] text-gray-500">
                                    {{ collect([$t->payee ? 'Payee: ' . $t->payee : null, $t->method ? ($methods[$t->method] ?? $t->method) : null, $t->reference ? 'Ref: ' . $t->reference : null])->filter()->implode(' · ') }}
                                    @if($t->receipt) · Receipt <a href="{{ route('receipt.show', $t->receipt->id) }}" class="text-blue-600 hover:underline">{{ $t->receipt->receipt_no }}</a>@endif
                                    · by {{ $t->createdBy->name ?? '-' }}
                                </div>
                                @unless($t->isVoid())
                                    <div class="text-[10px] text-gray-500">
                                        {{ $t->bankAccount->name ?? 'No bank account' }}
                                        @if($t->cleared_date)
                                            · <span class="text-emerald-700">On statement {{ $t->cleared_date->format('d/m/Y') }}</span>
                                        @else
                                            · <span class="text-amber-700">Not yet on statement</span>
                                        @endif
                                    </div>
                                @endunless
                                @if($t->isVoid())<div class="text-[10px] text-red-600 no-underline">Voided {{ $t->voided_at->format('d/m/Y') }}: {{ $t->void_reason }}</div>@endif
                            </td>
                            <td class="py-2 px-3 text-xs text-right">{{ $t->isCredit() ? number_format($t->amount, 2) : '' }}</td>
                            <td class="py-2 px-3 text-xs text-right">{{ ! $t->isCredit() ? number_format($t->amount, 2) : '' }}</td>
                            <td class="py-2 px-3 text-xs text-right font-medium">{{ number_format($t->running_balance, 2) }}</td>
                            @if($canVoid)
                                <td class="py-2 px-3 text-center">
                                    @php $locked = ($l = $lockFor($t)) && $t->txn_date->toDateString() <= $l; @endphp
                                    @if(! $t->isVoid() && $locked)
                                        <span class="material-icons text-gray-400 text-xs" title="Reconciled and signed off up to {{ \Carbon\Carbon::parse($l)->format('d/m/Y') }}: locked">lock</span>
                                    @endif
                                    @unless($t->isVoid() || $locked)
                                        <button type="button" title="Void entry" class="p-1 bg-red-50 hover:bg-red-100 border border-red-100" style="border-radius: 2px !important;"
                                                @click="voidTxn = @js(['url' => route('client-account.void', [$case->id, $t->id]), 'label' => $t->txn_date->format('d/m/Y') . ' · ' . $t->typeLabel() . ' · RM ' . number_format($t->amount, 2)]); modal = 'void'">
                                            <span class="material-icons text-red-600 text-xs">block</span>
                                        </button>
                                    @endunless
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-xs text-gray-500">No entries yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="text-[11px] text-gray-500 mt-3">Entries are never deleted. To correct a mistake, void the entry (with a reason) and record it again.</p>
        </div>
    </div>

    @if($canAdd)
        <div class="modal-overlay" x-show="modal === 'add'" x-cloak @click.self="close()">
            <form method="POST" action="{{ route('client-account.store', $case->id) }}" class="modal-panel" style="max-width: 36rem">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">account_balance_wallet</span>New client account entry</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                @if($banks->count() > 1)
                    <div class="mb-3">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Client bank account *</label>
                        <select name="bank_account_id" required class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Select...</option>
                            @foreach($banks as $b)<option value="{{ $b->id }}" @selected((string) old('bank_account_id') === (string) $b->id)>{{ $b->label() }}</option>@endforeach
                        </select>
                    </div>
                @elseif($banks->count() === 1)
                    <input type="hidden" name="bank_account_id" value="{{ $banks->first()->id }}">
                    <p class="text-[11px] text-gray-500 mb-3">Bank account: <span class="font-medium text-gray-700">{{ $banks->first()->label() }}</span></p>
                @endif
                @if($maxLock)
                    <p class="text-[11px] text-amber-700 mb-3">Reconciled and signed off up to {{ \Carbon\Carbon::parse($maxLock)->format('d/m/Y') }}: entries cannot be dated on or before that day.</p>
                @endif
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Type *</label>
                        <select name="type" x-model="type" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            @foreach($types as $key => $t)<option value="{{ $key }}">{{ $t['label'] }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Date *</label>
                        <input type="date" name="txn_date" required value="{{ old('txn_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Amount (RM) *</label>
                        <input type="number" name="amount" required step="0.01" min="0.01" value="{{ old('amount') }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <p class="text-[10px] text-gray-500 mt-1" x-show="type !== 'deposit'">Available: RM {{ number_format(max($balance, 0), 2) }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Method</label>
                        <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">-</option>
                            @foreach($methods as $key => $label)<option value="{{ $key }}" @selected(old('method') === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Description *</label>
                    <input type="text" name="description" required maxlength="255" value="{{ old('description') }}" placeholder="e.g. Deposit for court filing fees / Stamp duty for SPA" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Reference</label>
                        <input type="text" name="reference" maxlength="255" value="{{ old('reference') }}" placeholder="Cheque / transfer no." class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1" x-text="type === 'deposit' ? 'Received from' : 'Paid to'">Payee</label>
                        <input type="text" name="payee" maxlength="255" value="{{ old('payee') }}" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div x-show="type === 'transfer_to_office'" x-cloak class="p-3 bg-blue-50 border border-blue-100 mb-1" style="border-radius: 2px">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Settles invoice</label>
                    <select name="tax_invoice_id" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 mb-2">
                        <option value="">- None -</option>
                        @foreach($invoices as $inv)<option value="{{ $inv->id }}" @selected((string) old('tax_invoice_id') === (string) $inv->id)>{{ $inv->invoice_no }} (RM {{ number_format($inv->total, 2) }}, {{ str_replace('_', ' ', $inv->status) }})</option>@endforeach
                    </select>
                    <label class="flex items-center gap-2 text-xs text-gray-700">
                        <input type="hidden" name="create_receipt" value="0">
                        <input type="checkbox" name="create_receipt" value="1" class="rounded-sm border-gray-300" @checked(old('create_receipt', '1') === '1')>
                        Also create a confirmed office receipt for this amount
                    </label>
                    <p class="text-[10px] text-gray-500 mt-1">Only transfer money for work already billed to the client.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save entry</button>
                </div>
            </form>
        </div>
    @endif

    @if($canVoid)
        <div class="modal-overlay" x-show="modal === 'void'" x-cloak @click.self="close()">
            <form method="POST" :action="voidTxn.url" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">block</span>Void entry</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-800 font-medium mb-3" x-text="voidTxn.label"></p>
                <p class="text-[11px] text-gray-500 mb-3">The entry stays in the ledger marked VOID and no longer counts towards the balance. A linked office receipt will be cancelled.</p>
                <label class="block text-xs font-medium text-gray-700 mb-1">Reason *</label>
                <input type="text" name="void_reason" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Void entry</button>
                </div>
            </form>
        </div>
    @endif
</div>
@endsection
