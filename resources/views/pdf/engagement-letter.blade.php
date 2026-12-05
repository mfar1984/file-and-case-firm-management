@extends('pdf._layout')
@section('title', 'Letter of Engagement')
@section('content')
<table class="meta">
    <tr><td>Our Ref</td><td>:</td><td class="ref">{{ $case->case_number }}</td></tr>
    <tr><td>Date</td><td>:</td><td>{{ $today->format('d F Y') }}</td></tr>
</table>

<p style="margin-top:12px">
    <strong>{{ $client->name ?? 'Client' }}</strong><br>
    @if(!empty($client?->ic_passport))NRIC/Passport/Reg. No.: {{ $client->ic_passport }}<br>@endif
    @foreach($address as $line){{ $line }}<br>@endforeach
</p>

<p>Dear Sir/Madam,</p>

<h1>LETTER OF ENGAGEMENT<br><span style="font-size:11px">RE: {{ strtoupper($case->title ?: $case->case_number) }}</span></h1>

<p>Thank you for appointing <strong>{{ $firm->name }}</strong> ("the Firm") to act for you in the above matter. This letter sets out the scope of our engagement and the terms on which we will act. Please read it carefully.</p>

<p><strong>1. Scope of work</strong></p>
<p>{!! nl2br(e($scope)) !!}</p>
@if($case->client_role)<p>You will be represented in your capacity as <strong>{{ $case->client_role }}</strong>.</p>@endif
<p>Any work outside this scope (including appeals, enforcement or related proceedings) is not covered and will be the subject of a separate engagement or a written variation of this letter.</p>

<p><strong>2. Professional fees and disbursements</strong></p>
<table class="grid">
    <tr><th style="width:40%">Fee basis</th><td>{{ $fee_basis ?: 'As agreed / in accordance with the Solicitors\' Remuneration Order or scale fees where applicable' }}</td></tr>
    @if($professional_fee !== null)<tr><th>Professional fee</th><td>RM {{ number_format($professional_fee, 2) }} (excluding SST and disbursements)</td></tr>@endif
    @if($deposit !== null)<tr><th>Deposit on account</th><td>RM {{ number_format($deposit, 2) }}, payable upon acceptance of this letter</td></tr>@endif
</table>
<p>Disbursements (court filing fees, stamp duty, search fees, service and travelling costs and the like) are payable by you in addition to our fees. Money received from you for disbursements will be held in the Firm's client account and applied for that purpose.</p>

<p><strong>3. Your responsibilities</strong></p>
<ol>
    <li>To give us complete, accurate and timely instructions and documents.</li>
    <li>To inform us promptly of any change in your contact details or circumstances.</li>
    <li>To settle our invoices within the period stated on them.</li>
</ol>

<p><strong>4. Identification and anti-money laundering</strong></p>
<p>We are required by law to verify your identity and, where applicable, the source of funds. We may ask for identification documents before or during the engagement, and we may be unable to act or continue to act until these are provided.</p>

<p><strong>5. Confidentiality and conflicts</strong></p>
<p>We will keep your information confidential subject to our legal and professional obligations. We have carried out a conflict check on the parties known to us; please inform us immediately of any other party involved in this matter.</p>

<p><strong>6. Termination</strong></p>
<p>You may end this engagement at any time by notice in writing. We may cease to act on reasonable grounds and with reasonable notice. Fees and disbursements incurred up to termination remain payable.</p>

@if($additional_terms)
<p><strong>7. Additional terms</strong></p>
<p>{!! nl2br(e($additional_terms)) !!}</p>
@endif

<p>If you agree with the terms above, please sign and return a copy of this letter to us.</p>

<p>Yours faithfully,</p>
<table class="two-col sign">
    <tr>
        <td>
            <div class="sign-line">{{ $signatory }}<br><span class="muted">for and on behalf of {{ $firm->name }}</span></div>
        </td>
        <td>
            <p class="muted" style="margin:0">ACCEPTANCE BY CLIENT<br>I/We have read, understood and agree to the terms above.</p>
            <div class="sign-line">Name: {{ $client->name ?? '' }}<br>Date:</div>
        </td>
    </tr>
</table>
@endsection
