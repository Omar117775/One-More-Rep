@php
    $rtl = app()->getLocale() === 'ar';
    $align = $rtl ? 'right' : 'left';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>One More Rep</title>
</head>
<body dir="{{ $rtl ? 'rtl' : 'ltr' }}" style="margin:0;padding:0;background-color:#F3F5F9;font-family:Segoe UI,Tahoma,Arial,sans-serif;color:#0F172A;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $rtl ? 'rtl' : 'ltr' }}" style="background-color:#F3F5F9;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $rtl ? 'rtl' : 'ltr' }}" style="max-width:520px;background-color:#FFFFFF;border-radius:12px;padding:32px;">
<tr><td style="text-align: {{ $align }};font-size:20px;font-weight:700;letter-spacing:0.06em;color:#4338CA;padding-bottom:16px;">ONE MORE REP</td></tr>
<tr><td style="text-align: {{ $align }};font-size:16px;line-height:1.6;padding-bottom:8px;">{{ __('Hello,') }}</td></tr>
<tr><td style="text-align: {{ $align }};font-size:16px;line-height:1.6;padding-bottom:16px;">{{ $intro }}</td></tr>
<tr><td align="center" style="padding-bottom:16px;"><div dir="ltr" style="display:inline-block;font-family:Consolas,Menlo,monospace;font-size:32px;font-weight:700;letter-spacing:0.3em;background-color:#EEF2FF;color:#3730A3;border-radius:8px;padding:12px 20px;">{{ $code }}</div></td></tr>
<tr><td style="text-align: {{ $align }};font-size:14px;line-height:1.6;color:#334155;padding-bottom:8px;">{{ __('This code expires in :minutes minutes.', ['minutes' => $minutes]) }}</td></tr>
<tr><td style="text-align: {{ $align }};font-size:14px;line-height:1.6;color:#55627A;">{{ __('If you did not request this, you can safely ignore this email.') }}</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
