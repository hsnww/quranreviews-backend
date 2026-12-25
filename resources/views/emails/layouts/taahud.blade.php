<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'تعاهُد' }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f4f1;font-family:Tahoma,Arial,sans-serif;color:#1f2937;direction:rtl;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f3f4f1;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background-color:#ffffff;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#2c5530;padding:20px 28px;text-align:center;">
                            <a href="{{ config('app.frontend_url') }}" style="color:#ffffff;font-size:24px;font-weight:bold;text-decoration:none;">تعاهُد</a>
                            <div style="color:#d1e7d3;font-size:13px;margin-top:4px;">منصة مراجعة القرآن الكريم</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;font-size:16px;line-height:1.9;text-align:right;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 28px;border-top:1px solid #e5e7eb;font-size:12px;line-height:1.8;color:#6b7280;text-align:center;">
                            @yield('footer')
                            <div><a href="{{ config('app.frontend_url') }}" style="color:#6b7280;">quranrevision.app</a></div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
