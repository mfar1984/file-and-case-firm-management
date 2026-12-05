{{-- Letterhead for firm-level reports. Expects $firm (name, registration_number, address, phone, email) and $title. --}}
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    h1 { font-size: 14px; margin: 0 0 2px; }
    .muted { color: #555; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 6px; }
    .grid th { background: #1e3a8a; color: #fff; text-align: left; font-size: 9px; text-transform: uppercase; }
    .grid td { border-bottom: 1px solid #e5e7eb; }
    .right { text-align: right; }
    .bold { font-weight: bold; }
    .box { border: 1px solid #d1d5db; margin-bottom: 10px; }
    .box-title { background: #f3f4f6; padding: 5px 6px; font-weight: bold; border-bottom: 1px solid #d1d5db; }
    .ok { background: #ecfdf5; color: #065f46; }
    .bad { background: #fef2f2; color: #991b1b; }
    .letterhead { border-bottom: 2px solid #1e3a8a; padding-bottom: 6px; margin-bottom: 10px; }
</style>
<div class="letterhead">
    <div class="bold" style="font-size: 13px">{{ $firm->name }}@if($firm->registration_number) <span class="muted" style="font-size: 9px">({{ $firm->registration_number }})</span>@endif</div>
    @if($firm->address)<div class="muted">{{ $firm->address }}</div>@endif
    <div class="muted">{{ collect([$firm->phone ? 'Tel: ' . $firm->phone : null, $firm->email])->filter()->implode(' · ') }}</div>
</div>
<h1>{{ $title }}</h1>
