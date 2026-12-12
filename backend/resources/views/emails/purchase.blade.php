<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $mailSubject }}</title>
</head>
<body style="margin:0;background:#f5f7fb;font-family:Inter,'Segoe UI',Arial,sans-serif;color:#1e293b">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fb;padding:24px 12px">
        <tr><td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border-radius:16px;border:1px solid #e5e9f0;overflow:hidden">
                <tr><td style="padding:24px 30px 16px;background:#ffffff;border-bottom:1px solid #f1f5f9">
                    <a href="https://mymerchantnavy.com" target="_blank" style="display:inline-block;text-decoration:none">
                        <img src="https://mymerchantnavy.com/wp-content/uploads/2026/07/mmn-brand-logo-cropped.png" alt="My Merchant Navy" width="180" height="32" style="display:block;height:32px;width:180px;max-width:100%;border:0">
                    </a>
                </td></tr>
                @if(!empty($heading))
                <tr><td style="padding:18px 30px 0">
                    <h2 style="margin:0;font-size:20px;font-weight:700;color:#0b1e3d">{{ $heading }}</h2>
                </td></tr>
                @endif
                <tr><td style="padding:14px 30px 28px;font-size:15px;line-height:1.65;color:#334155">
                    {!! $bodyHtml !!}
                </td></tr>
            </table>
            <p style="margin:14px 0 0;font-size:12px;color:#94a3b8">© {{ date('Y') }} My Merchant Navy</p>
        </td></tr>
    </table>
</body>
</html>
