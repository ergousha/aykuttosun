<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Aykut Tosun')</title>
</head>

<body
    style="margin:0;padding:0;background-color:#f6f3ec;color:#1f2421;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;line-height:1.6;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
        style="background-color:#f6f3ec;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                    style="max-width:600px;background-color:#ffffff;border:1px solid #e6dfd1;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td
                            style="padding:20px 28px;background-color:#1c2321;color:#f6f3ec;border-bottom:3px solid #c5a25d;">
                            <strong style="font-size:18px;letter-spacing:0.3px;">Aykut Tosun</strong>
                            <span style="display:block;font-size:12px;color:#d6c7a7;margin-top:2px;">Tevhidhâne
                                Etkinlik Bilgilendirmesi</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td
                            style="padding:16px 28px;background-color:#faf8f3;border-top:1px solid #ece6d9;font-size:12px;color:#6c6a63;">
                            Bu e-posta, <a href="{{ url('/') }}"
                                style="color:#8c6d2f;text-decoration:none;">aykuttosun.org</a> üzerindeki etkinlik
                            başvurunuz kapsamında otomatik olarak gönderilmiştir.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
