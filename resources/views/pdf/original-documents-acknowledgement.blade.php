@extends('pdf._layout')
@section('title', $isReturn ? 'Acknowledgement of Return' : 'Acknowledgement of Receipt')
@section('content')
<h1>
    {{ $isReturn ? 'AKUAN TERIMA PEMULANGAN DOKUMEN ASAL' : 'AKUAN TERIMA DOKUMEN ASAL' }}<br>
    <span style="font-size:10.5px">{{ $isReturn ? 'ACKNOWLEDGEMENT OF RETURN OF ORIGINAL DOCUMENTS' : 'ACKNOWLEDGEMENT OF RECEIPT OF ORIGINAL DOCUMENTS' }}</span>
</h1>

<table class="meta">
    <tr><td>Rujukan / Our Ref</td><td>:</td><td class="ref">{{ $case->case_number }}</td></tr>
    <tr><td>Perkara / Matter</td><td>:</td><td>{{ $case->title ?: '-' }}</td></tr>
    <tr><td>Anakguam / Client</td><td>:</td><td>{{ $client->name ?? '-' }}{{ !empty($client?->ic_passport) ? ' (' . $client->ic_passport . ')' : '' }}</td></tr>
    <tr><td>Tarikh / Date</td><td>:</td><td>{{ $today->format('d/m/Y') }}</td></tr>
</table>

<p style="margin-top:10px">
@if($isReturn)
    Saya/Kami mengaku telah menerima kembali dokumen asal berikut daripada {{ $firm->name }} dalam keadaan baik.<br>
    <span class="muted">I/We acknowledge that the following original documents have been returned to me/us by {{ $firm->name }} in good order.</span>
@else
    {{ $firm->name }} mengaku telah menerima dokumen asal berikut untuk simpanan dan tindakan dalam perkara di atas.<br>
    <span class="muted">{{ $firm->name }} acknowledges receipt of the following original documents for safekeeping and use in the above matter.</span>
@endif
</p>

<table class="grid">
    <tr>
        <th style="width:6%">No.</th>
        <th>Dokumen / Document</th>
        <th style="width:15%">Diterima / Received</th>
        @if($isReturn)
            <th style="width:15%">Dipulangkan / Returned</th>
            <th style="width:22%">Kepada / To</th>
        @else
            <th style="width:22%">Daripada / From</th>
        @endif
    </tr>
    @foreach($docs as $i => $doc)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $doc->description }}@if($doc->notes)<br><span class="muted">{{ $doc->notes }}</span>@endif</td>
            <td>{{ optional($doc->received_at)->format('d/m/Y') }}</td>
            @if($isReturn)
                <td>{{ optional($doc->returned_at)->format('d/m/Y') }}</td>
                <td>{{ $doc->returned_to }}{{ $doc->returned_to_ic ? ' (' . $doc->returned_to_ic . ')' : '' }}</td>
            @else
                <td>{{ $doc->received_from ?: ($client->name ?? '-') }}</td>
            @endif
        </tr>
    @endforeach
</table>

<table class="two-col sign">
    <tr>
        <td>
            @if($isReturn)
                <div class="sign-line">Diserahkan oleh / Released by<br>{{ $staff->name ?? '' }}<br><span class="muted">{{ $firm->name }}</span></div>
            @else
                <div class="sign-line">Diterima oleh / Received by<br>{{ $staff->name ?? '' }}<br><span class="muted">{{ $firm->name }}</span></div>
            @endif
        </td>
        <td>
            @if($isReturn)
                @php $receiver = $docs->first(); @endphp
                <div class="sign-line">Diterima oleh / Received by<br>Nama / Name: {{ $receiver->returned_to }}<br>No. K/P / NRIC: {{ $receiver->returned_to_ic }}</div>
            @else
                <div class="sign-line">Diserahkan oleh / Delivered by<br>Nama / Name: {{ $docs->first()->received_from ?: ($client->name ?? '') }}<br>No. K/P / NRIC:</div>
            @endif
        </td>
    </tr>
</table>
@endsection
