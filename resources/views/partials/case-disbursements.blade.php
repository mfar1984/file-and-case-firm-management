{{-- Disbursements: payment vouchers and bills charged to this case. Expects $case. --}}
@php
    $caseVouchers = \App\Models\Voucher::forFirm($case->firm_id)->where('case_id', $case->id)->orderByDesc('payment_date')->get();
    $caseBills = \App\Models\Bill::forFirm($case->firm_id)->where('case_id', $case->id)->orderByDesc('bill_date')->get();
    $disbursementRows = $caseVouchers->map(fn ($v) => (object) [
        'type' => 'Voucher', 'ref' => $v->voucher_no, 'url' => route('voucher.show', $v->id),
        'date' => $v->payment_date, 'party' => $v->payee_name, 'status' => $v->status, 'amount' => (float) $v->total_amount,
    ])->concat($caseBills->map(fn ($b) => (object) [
        'type' => 'Bill', 'ref' => $b->bill_no, 'url' => route('bill.show', $b->id),
        'date' => $b->bill_date, 'party' => $b->vendor_name, 'status' => $b->status, 'amount' => (float) $b->total_amount,
    ]))->sortByDesc(fn ($r) => optional($r->date)->timestamp ?? 0)->values();
    $disbursementTotal = $disbursementRows->where('status', '!=', 'cancelled')->sum('amount');
    $disbursementPaid = $disbursementRows->where('status', 'paid')->sum('amount');
@endphp
<div class="mt-6 pt-4 border-t border-gray-200">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-xs font-semibold text-gray-800 flex items-center">
            <span class="material-icons text-orange-600 text-base mr-2">payments</span>
            Disbursements ({{ $disbursementRows->count() }})
        </h3>
        <div class="flex items-center gap-2">
            @can('create-vouchers')
                <a href="{{ route('voucher.create', ['case_id' => $case->id]) }}" class="bg-white border border-gray-300 text-gray-700 px-3 py-1 text-[11px] font-medium hover:bg-gray-50" style="border-radius: 2px !important;">Add Voucher</a>
            @endcan
            @can('create-bills')
                <a href="{{ route('bill.create', ['case_id' => $case->id]) }}" class="bg-white border border-gray-300 text-gray-700 px-3 py-1 text-[11px] font-medium hover:bg-gray-50" style="border-radius: 2px !important;">Add Bill</a>
            @endcan
        </div>
    </div>
    <div class="bg-white border border-gray-200 rounded-sm overflow-x-auto">
        <table class="min-w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left text-[10px] text-gray-600">Type</th>
                    <th class="px-3 py-2 text-left text-[10px] text-gray-600">Ref</th>
                    <th class="px-3 py-2 text-left text-[10px] text-gray-600">Date</th>
                    <th class="px-3 py-2 text-left text-[10px] text-gray-600">Payee / Vendor</th>
                    <th class="px-3 py-2 text-left text-[10px] text-gray-600">Status</th>
                    <th class="px-3 py-2 text-right text-[10px] text-gray-600">Amount (RM)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($disbursementRows as $row)
                    <tr class="{{ $row->status === 'cancelled' ? 'text-gray-400 line-through' : '' }}">
                        <td class="px-3 py-2 text-[11px]">{{ $row->type }}</td>
                        <td class="px-3 py-2 text-[11px]"><a href="{{ $row->url }}" class="text-blue-600 hover:underline">{{ $row->ref }}</a></td>
                        <td class="px-3 py-2 text-[11px]">{{ optional($row->date)->format('d/m/Y') }}</td>
                        <td class="px-3 py-2 text-[11px]">{{ $row->party }}</td>
                        <td class="px-3 py-2 text-[11px]">{{ ucfirst($row->status) }}</td>
                        <td class="px-3 py-2 text-[11px] text-right">{{ number_format($row->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td class="px-3 py-3 text-[11px] text-gray-500" colspan="6">No vouchers or bills charged to this case yet.</td></tr>
                @endforelse
            </tbody>
            @if($disbursementRows->isNotEmpty())
                <tfoot class="bg-gray-50">
                    <tr>
                        <td class="px-3 py-2 text-[11px] font-semibold text-gray-700" colspan="5">Total disbursements (excl. cancelled) &middot; Paid: RM {{ number_format($disbursementPaid, 2) }}</td>
                        <td class="px-3 py-2 text-[11px] text-right font-semibold text-gray-900">{{ number_format($disbursementTotal, 2) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
