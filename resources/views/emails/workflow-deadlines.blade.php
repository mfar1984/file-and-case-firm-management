<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Case deadlines</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; max-width: 640px; margin: 0 auto; padding: 20px; font-size: 14px;">
    <div style="background: #1d4ed8; color: #fff; padding: 16px 20px;">
        <strong style="font-size: 16px;">Case deadlines</strong>
        @if($firmName)<div style="font-size: 12px; opacity: .85;">{{ $firmName }}</div>@endif
    </div>
    <div style="border: 1px solid #e5e7eb; border-top: 0; padding: 20px;">
        <p style="margin-top: 0;">Hello {{ $userName }},</p>
        <p>These workflow steps on your cases need attention:</p>
        <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
            <thead>
                <tr style="background: #f3f4f6; text-align: left;">
                    <th style="padding: 8px; border-bottom: 1px solid #e5e7eb;">Case</th>
                    <th style="padding: 8px; border-bottom: 1px solid #e5e7eb;">Step</th>
                    <th style="padding: 8px; border-bottom: 1px solid #e5e7eb;">Due</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td style="padding: 8px; border-bottom: 1px solid #f3f4f6; vertical-align: top;">
                            <a href="{{ $item['url'] }}" style="color: #1d4ed8;">{{ $item['case_number'] }}</a>
                            @if($item['case_title'])<div style="color: #6b7280; font-size: 12px;">{{ \Illuminate\Support\Str::limit($item['case_title'], 60) }}</div>@endif
                        </td>
                        <td style="padding: 8px; border-bottom: 1px solid #f3f4f6; vertical-align: top;">{{ $item['step'] }}</td>
                        <td style="padding: 8px; border-bottom: 1px solid #f3f4f6; vertical-align: top; white-space: nowrap; color: {{ $item['overdue'] ? '#b91c1c' : '#92400e' }};">
                            {{ $item['due'] }}<br>
                            <span style="font-size: 12px;">
                                @if($item['overdue']) Overdue {{ abs($item['days']) }} day(s) @elseif($item['days'] === 0) Due today @else {{ $item['days'] }} day(s) left @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p style="color: #6b7280; font-size: 12px; margin-bottom: 0;">You get this email because you created or are assigned to these cases.</p>
    </div>
</body>
</html>
