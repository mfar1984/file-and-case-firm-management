<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Client Account Reconciliation</title></head>
<body>
@php $rm = fn ($v) => number_format((float) $v, 2); $ok = fn ($v) => abs((float) $v) < 0.005; $title = 'Client Account Reconciliation Statement'; @endphp
@include('pdf._report-head')
<div class="muted" style="margin-bottom: 10px">
    {{ $rec->bankAccount->label() }} · as at {{ $rec->period_end->format('d/m/Y') }} ·
    {{ $rec->isSignedOff() ? 'Signed off' : 'DRAFT (not signed off)' }}
</div>

<div class="box">
    <div class="box-title">1. Bank statement to cash book</div>
    <table>
        <tr><td>Balance per bank statement at {{ $rec->period_end->format('d/m/Y') }}</td><td class="right">{{ $rm($f['statement']) }}</td></tr>
        <tr><td>Add: deposits not yet on the statement</td><td class="right">{{ $rm($f['uncleared_deposits_total']) }}</td></tr>
        <tr><td>Less: payments not yet presented</td><td class="right">({{ $rm($f['unpresented_payments_total']) }})</td></tr>
        <tr class="bold"><td>Adjusted bank balance</td><td class="right">{{ $rm($f['adjusted_bank']) }}</td></tr>
        <tr class="bold"><td>Balance per cash book</td><td class="right">{{ $rm($f['cash_book']) }}</td></tr>
        <tr class="bold {{ $ok($f['bank_difference']) ? 'ok' : 'bad' }}"><td>Difference</td><td class="right">{{ $rm($f['bank_difference']) }}</td></tr>
    </table>
</div>

<div class="box">
    <div class="box-title">2. Cash book to client ledgers</div>
    <table>
        <tr><td>Cash book{{ $f['other_client_banks'] ? ', all client bank accounts' : '' }}</td><td class="right">{{ $rm($f['all_client_cash_books']) }}</td></tr>
        <tr><td>Total of client ledger balances</td><td class="right">{{ $rm($f['ledger_total']) }}</td></tr>
        <tr class="bold {{ $ok($f['ledger_difference']) ? 'ok' : 'bad' }}"><td>Difference</td><td class="right">{{ $rm($f['ledger_difference']) }}</td></tr>
    </table>
</div>

@foreach(['Deposits not yet on the statement' => $f['uncleared_deposits'], 'Payments not yet presented' => $f['unpresented_payments']] as $heading => $items)
    <div class="box">
        <div class="box-title">{{ $heading }}</div>
        <table class="grid">
            <tr><th>Date</th><th>Case</th><th>Details</th><th>Reference</th><th class="right">RM</th></tr>
            @forelse($items as $t)
                <tr><td>{{ $t->txn_date->format('d/m/Y') }}</td><td>{{ $t->courtCase->case_number ?? $t->case_id }}</td><td>{{ $t->description }}</td><td>{{ $t->reference }}</td><td class="right">{{ $rm($t->amount) }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">None.</td></tr>
            @endforelse
        </table>
    </div>
@endforeach

<div class="box">
    <div class="box-title">Client ledger balances at {{ $rec->period_end->format('d/m/Y') }}</div>
    <table class="grid">
        <tr><th>Case</th><th>Client</th><th class="right">RM</th></tr>
        @foreach($f['case_balances']->filter(fn ($b) => abs($b->balance) >= 0.005) as $b)
            <tr><td>{{ $b->case->case_number ?? $b->case_id }}</td><td>{{ $b->client_name }}</td><td class="right {{ $b->balance < 0 ? 'bad' : '' }}">{{ $rm($b->balance) }}</td></tr>
        @endforeach
        <tr class="bold"><td colspan="2">Total</td><td class="right">{{ $rm($f['ledger_total']) }}</td></tr>
    </table>
</div>

@if($rec->notes)<p><span class="bold">Notes:</span> {{ $rec->notes }}</p>@endif

<table style="margin-top: 24px">
    <tr>
        <td style="width: 50%">Prepared by: {{ $rec->preparedBy->name ?? '-' }}<br><span class="muted">{{ $rec->created_at?->format('d/m/Y') }}</span></td>
        <td>Signed off by: {{ $rec->signedOffBy->name ?? '________________' }}<br><span class="muted">{{ $rec->signed_off_at?->format('d/m/Y H:i') }}</span></td>
    </tr>
</table>
</body></html>
