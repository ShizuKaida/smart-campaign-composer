{{--
    Campaign email template (D-32). Every text below is already personalized and is escaped here; Claude never writes
    HTML. Tables and inline styles keep the layout intact in email clients. Changing the output means changing the
    template version in MessageRenderer (D-41).
--}}
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f3f4f6;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                       style="max-width:600px;background:#ffffff;border-radius:8px;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
                    <tr>
                        <td style="padding:20px 32px;border-bottom:1px solid #e5e7eb;font-size:18px;font-weight:bold;color:#2563eb;">
                            {{ config('shop.name') }}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px 32px 8px;">
                            <h1 style="margin:0 0 16px;font-size:24px;line-height:1.3;color:#111827;">{{ $headline }}</h1>
                            @foreach ($paragraphs as $paragraph)
                                <p style="margin:0 0 16px;font-size:16px;line-height:1.6;">{{ $paragraph }}</p>
                            @endforeach
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:8px 32px 32px;">
                            <a href="{{ $link }}"
                               style="display:inline-block;padding:14px 28px;background:#2563eb;color:#ffffff;font-size:16px;font-weight:bold;text-decoration:none;border-radius:6px;">
                                {{ $buttonText }}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px;border-top:1px solid #e5e7eb;font-size:12px;line-height:1.5;color:#6b7280;">
                            Bu e-postayı {{ config('shop.name') }} kampanyalarına izin verdiğiniz için aldınız.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
