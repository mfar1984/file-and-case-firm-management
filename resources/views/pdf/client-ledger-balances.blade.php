<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Client Ledger Balances</title></head>
<body>
@php
    $labels = ['balance' => 'Cases with a balance', 'debit' => 'Debit (overdrawn) balances', 'dormant' => 'Dormant balances (no entry for ' . $dormantMonths . ' months)', 'all' => 'All cases with entries'];
    $title = 'Client Ledger Balances as at ' . $asAt->format('d/m/Y');
@endphp
@include('pdf._report-head')
<div class="muted" style="margin-bottom: 10px">{{ $labels[$filter] ?? '' }} · printed {{ now()->format('d/m/Y H:i') }}</div>
<table class="grid">
    <tr><th>Case</th><th>Title</th><th>Client</th><th>Last entry</th><th class="right">Balance (RM)</th><th>Note</th></tr>
    @forelse($rows as $r)
        <tr>
            <td>{{ $r->case->case_number ?? $r->case_id }}</td>
            <td>{{ \Illuminate\Support\Str::limit($r->case->title ?? '', 40) }}</td>
            <td>{{ $r->client_name }}</td>
            <td>{{ $r->last_txn?->format('d/m/Y') }}</td>
            <td class="right {{ $r->debit ? 'bad' : '' }}">{{ number_format($r->balance, 2) }}</td>
            <td>{{ collect([$r->debit ? 'Debit balance' : null, $r->dormant ? 'Dormant' : null])->filter()->implode(', ') }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">Nothing to show.</td></tr>
    @endforelse
    <tr class="bold"><td colspan="4">Total</td><td class="right">{{ number_format($total, 2) }}</td><td></td></tr>
</table>
</body></html>
