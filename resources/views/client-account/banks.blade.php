@extends('layouts.app')

@section('breadcrumb')
    Accounting > Client Account > Bank Accounts
@endsection

@section('content')
@php $types = \App\Models\BankAccount::TYPES; @endphp
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full"
     x-data="{ modal: {{ $errors->any() ? "'form'" : 'null' }}, form: @js(['id' => old('id'), 'name' => old('name', ''), 'bank_name' => old('bank_name', ''), 'account_number' => old('account_number', ''), 'type' => old('type', 'client'), 'is_active' => true]),
               open(a) { this.form = a ? { ...a } : { id: null, name: '', bank_name: '', account_number: '', type: 'client', is_active: true }; this.modal = 'form'; } }"
     @keydown.escape.window="modal = null">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200 flex flex-col md:flex-row md:justify-between md:items-start gap-4">
            <div>
                <div class="flex items-center">
                    <span class="material-icons mr-2 text-blue-600">account_balance</span>
                    <h1 class="text-lg md:text-xl font-bold text-gray-800">Bank Accounts</h1>
                </div>
                <p class="text-xs text-gray-500 mt-1 ml-8">The firm's bank accounts. Every client account entry is recorded against a client (trust) bank account, which is reconciled each month.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('client-account.reconciliations.index') }}" class="btn btn-secondary"><span class="material-icons text-xs mr-1">fact_check</span>Reconciliations</a>
                <button type="button" class="btn btn-primary" @click="open(null)"><span class="material-icons text-xs mr-1">add</span>Add Bank Account</button>
            </div>
        </div>
        <div class="p-4 md:p-6 overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr class="bg-primary-light text-white uppercase text-xs">
                        <th class="py-3 px-4 text-left">Name</th>
                        <th class="py-3 px-4 text-left">Bank / Account No.</th>
                        <th class="py-3 px-4 text-left">Type</th>
                        <th class="py-3 px-4 text-right">Entries</th>
                        <th class="py-3 px-4 text-left">Status</th>
                        <th class="py-3 px-4 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($accounts as $a)
                        <tr class="hover:bg-gray-50 {{ $a->is_active ? '' : 'text-gray-400' }}">
                            <td class="py-2 px-4 text-xs font-medium">{{ $a->name }}</td>
                            <td class="py-2 px-4 text-xs">{{ trim(($a->bank_name ?? '') . ' ' . ($a->account_number ?? '')) ?: '-' }}</td>
                            <td class="py-2 px-4 text-xs"><span class="inline-block px-1.5 py-0.5 text-[10px] font-semibold rounded-sm {{ $a->type === 'client' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-700' }}">{{ $types[$a->type] ?? $a->type }}</span></td>
                            <td class="py-2 px-4 text-xs text-right">{{ $a->transactions_count }}</td>
                            <td class="py-2 px-4 text-xs">{{ $a->is_active ? 'Active' : 'Inactive' }}</td>
                            <td class="py-2 px-4 text-center whitespace-nowrap">
                                <button type="button" title="Edit" class="p-1 bg-blue-50 hover:bg-blue-100 border border-blue-100" style="border-radius: 2px !important;"
                                        @click="open(@js(['id' => $a->id, 'name' => $a->name, 'bank_name' => $a->bank_name, 'account_number' => $a->account_number, 'type' => $a->type, 'is_active' => $a->is_active]))">
                                    <span class="material-icons text-blue-600 text-xs">edit</span>
                                </button>
                                @if(! $a->transactions_count && ! $a->reconciliations_count)
                                    <form method="POST" action="{{ route('bank-accounts.destroy', $a->id) }}" class="inline" data-confirm="Delete bank account {{ $a->name }}?">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Delete" class="p-1 bg-red-50 hover:bg-red-100 border border-red-100" style="border-radius: 2px !important;"><span class="material-icons text-red-600 text-xs">delete</span></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-xs text-gray-500">No bank accounts yet. Add the firm's client (trust) account first.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="text-[11px] text-gray-500 mt-3">Starting out with client money already in the bank? Record each case's balance as a deposit dated on the start date ("Balance brought forward"), so the client ledgers add up to the bank balance.</p>
        </div>
    </div>

    <div class="modal-overlay" x-show="modal === 'form'" x-cloak @click.self="modal = null">
        <form method="POST" :action="form.id ? @js(url('/client-account/banks')) + '/' + form.id : @js(route('bank-accounts.store'))" class="modal-panel">
            @csrf
            <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
            <input type="hidden" name="id" :value="form.id">
            <div class="modal-header">
                <h3 class="modal-title"><span class="material-icons">account_balance</span><span x-text="form.id ? 'Edit bank account' : 'Add bank account'"></span></h3>
                <button type="button" class="modal-close" @click="modal = null" aria-label="Close"><span class="material-icons">close</span></button>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Name *</label>
                    <input type="text" name="name" x-model="form.name" required maxlength="255" placeholder="e.g. Client Account" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Bank</label>
                        <input type="text" name="bank_name" x-model="form.bank_name" maxlength="255" placeholder="e.g. Maybank" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Account no.</label>
                        <input type="text" name="account_number" x-model="form.account_number" maxlength="50" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Type *</label>
                    <select name="type" x-model="form.type" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs">
                        @foreach($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 text-xs text-gray-700" x-show="form.id">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded-sm border-gray-300"> Active (inactive accounts cannot take new entries)
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" @click="modal = null">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection
