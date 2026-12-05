@extends('pdf._layout')
@section('title', 'Closing Letter')
@section('content')
<table class="meta">
    <tr><td>Our Ref</td><td>:</td><td class="ref">{{ $case->case_number }}</td></tr>
    <tr><td>Date</td><td>:</td><td>{{ $today->format('d F Y') }}</td></tr>
</table>

<p style="margin-top:12px">
    <strong>{{ $client->name ?? 'Client' }}</strong><br>
    @foreach($address as $line){{ $line }}<br>@endforeach
</p>

<p>Dear Sir/Madam,</p>

<h1>CLOSURE OF FILE<br><span style="font-size:11px">RE: {{ strtoupper($case->title ?: $case->case_number) }}</span></h1>

<p>We write to inform you that the above matter has come to an end and that we are closing our file.</p>

<p><strong>1. Outcome</strong></p>
<p>{!! nl2br(e($outcome)) !!}</p>

<p><strong>2. Accounts</strong></p>
<table class="grid">
    <tr><th style="width:50%">Total billed (tax invoices)</th><td class="right">RM {{ number_format($totals['invoiced'], 2) }}</td></tr>
    <tr><th>Total received</th><td class="right">RM {{ number_format($totals['paid'], 2) }}</td></tr>
    <tr><th>Outstanding balance</th><td class="right"><strong>RM {{ number_format($totals['balance'], 2) }}</strong></td></tr>
    @if($totals['client_account'] !== null)<tr><th>Balance held in client account</th><td class="right">RM {{ number_format($totals['client_account'], 2) }}</td></tr>@endif
</table>
@if($totals['balance'] > 0)
    <p>Kindly settle the outstanding balance at your earliest convenience.</p>
@endif
@if(($totals['client_account'] ?? 0) > 0)
    <p>The balance held in our client account on your behalf will be refunded to you or dealt with according to your instructions.</p>
@endif

<p><strong>3. Your documents</strong></p>
@if($originals->isEmpty())
    <p>We do not hold any of your original documents for this matter.</p>
@else
    <table class="grid">
        <tr><th>Document</th><th style="width:22%">Received</th><th style="width:30%">Returned</th></tr>
        @foreach($originals as $doc)
            <tr>
                <td>{{ $doc->description }}</td>
                <td>{{ optional($doc->received_at)->format('d/m/Y') }}</td>
                <td>{{ $doc->returned_at ? $doc->returned_at->format('d/m/Y') . ($doc->returned_to ? ' to ' . $doc->returned_to : '') : 'Still held by the Firm' }}</td>
            </tr>
        @endforeach
    </table>
    @if($originals->whereNull('returned_at')->isNotEmpty())
        <p>Please arrange to collect the original documents still held by us.</p>
    @endif
@endif

@if($notes)
<p><strong>4. Other matters</strong></p>
<p>{!! nl2br(e($notes)) !!}</p>
@endif

<p><strong>Retention of file.</strong> Our file will be kept in storage{{ $case->retention_until ? ' until ' . $case->retention_until->format('d F Y') : '' }}, after which it may be destroyed without further notice. Please let us know in writing if you require any document from it before then.</p>

<p>Thank you for entrusting this matter to us. Please do not hesitate to contact us should you need further assistance.</p>

<p>Yours faithfully,</p>
<div class="sign-line">{{ $signatory }}<br><span class="muted">for and on behalf of {{ $firm->name }}</span></div>
@endsection
