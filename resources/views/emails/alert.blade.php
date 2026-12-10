<!DOCTYPE html>
<html>
<body style="margin:0;padding:20px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#222;">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:860px;margin:auto;background:#fff;border-radius:6px;overflow:hidden;">
    <tr><td style="background:{{ $color }};color:#fff;padding:16px 20px;font-size:18px;font-weight:bold;">{{ $heading }}</td></tr>
    <tr><td style="padding:16px 20px;font-size:14px;">{{ $intro }}</td></tr>
    <tr><td style="padding:0 20px 20px;">
        @if (count($rows))
        <table width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:13px;">
            <tr style="background:#f0f0f0;">
                @foreach (array_keys($rows[0]) as $col)
                    <th align="left" style="border:1px solid #ddd;">{{ $col }}</th>
                @endforeach
            </tr>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row as $val)
                        <td style="border:1px solid #ddd;">
                            @if (is_string($val) && str_starts_with($val, 'http'))
                                <a href="{{ $val }}" target="_blank" style="color:#0563c1;">View image</a>
                            @else
                                {{ $val }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
        @endif
    </td></tr>
    <tr><td style="padding:12px 20px;font-size:11px;color:#888;border-top:1px solid #eee;">
        Automated alert from {{ \App\Models\AlertMailSetting::current()->from_name ?: config('app.name') }} &middot; {{ now('Asia/Kolkata')->format('d M Y, h:i:s A') }} IST
    </td></tr>
</table>
</body>
</html>
