<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
    @page { margin: 38mm 20mm 22mm 20mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; line-height: 1.55; }
    .letterhead { position: fixed; top: -31mm; left: 0; right: 0; text-align: center; border-bottom: 2px solid #1e3a8a; padding-bottom: 6px; }
    .letterhead .name { font-size: 16px; font-weight: bold; color: #1e3a8a; letter-spacing: .5px; }
    .letterhead .reg { font-size: 9px; color: #444; }
    .letterhead .contact { font-size: 9px; color: #444; }
    .footer { position: fixed; bottom: -14mm; left: 0; right: 0; text-align: center; font-size: 8.5px; color: #666; border-top: 1px solid #ddd; padding-top: 4px; }
    h1 { font-size: 13px; text-align: center; text-decoration: underline; margin: 14px 0 12px; }
    table.meta td { padding: 1px 6px 1px 0; vertical-align: top; }
    table.grid { width: 100%; border-collapse: collapse; margin: 8px 0; }
    table.grid th, table.grid td { border: 1px solid #999; padding: 4px 6px; text-align: left; vertical-align: top; }
    table.grid th { background: #eef2ff; font-size: 9.5px; }
    .right { text-align: right; }
    .muted { color: #555; }
    .sign { margin-top: 36px; }
    .sign-line { border-top: 1px solid #000; width: 210px; margin-top: 46px; padding-top: 3px; }
    .two-col { width: 100%; }
    .two-col td { width: 50%; vertical-align: top; }
    p { margin: 0 0 8px; }
    ol, ul { margin: 0 0 8px 18px; padding: 0; }
    .ref { font-weight: bold; }
</style>
</head>
<body>
<div class="letterhead">
    <div class="name">{{ strtoupper($firm->name) }}</div>
    @if($firm->registration_number)<div class="reg">({{ $firm->registration_number }})</div>@endif
    @if($firm->address)<div class="contact">{{ preg_replace('/\s*\n\s*/', ', ', trim($firm->address)) }}</div>@endif
    <div class="contact">
        @if($firm->phone)Tel: {{ $firm->phone }}@endif
        @if($firm->fax) &nbsp;|&nbsp; Fax: {{ $firm->fax }}@endif
        @if($firm->email) &nbsp;|&nbsp; Email: {{ $firm->email }}@endif
        @if($firm->website) &nbsp;|&nbsp; {{ $firm->website }}@endif
    </div>
</div>
<div class="footer">{{ $firm->name }} &middot; Ref: {{ $case->case_number }} &middot; Generated {{ $today->format('d/m/Y H:i') }}</div>

@yield('content')
</body>
</html>
