<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;">

<tr><td align="center" style="padding:22px 24px;border-bottom:3px solid #3730a3;">
@if ($logo)
<img src="{{ $logo }}" alt="{{ $company }}" style="max-height:56px;max-width:240px;display:block;border:0;">
@else
<span style="font-size:20px;font-weight:bold;color:#3730a3;">{{ $company }}</span>
@endif
</td></tr>

<tr><td style="padding:28px 32px;font-size:15px;line-height:1.6;">
<p style="margin:0 0 14px;font-weight:bold;font-size:16px;">Hello {{ $name }},</p>
<p style="margin:0 0 18px;color:#4b5563;">{{ $from ? 'A new notice has been published by '.$from.':' : 'A new notice has been published:' }}</p>

@if ($priority !== 'normal')
<p style="margin:0 0 8px;"><span style="display:inline-block;padding:3px 10px;border-radius:12px;font-size:12px;font-weight:bold;color:{{ $priority === 'urgent' ? '#991b1b' : '#9a3412' }};background:{{ $priority === 'urgent' ? '#fee2e2' : '#ffedd5' }};">{{ ucfirst($priority) }}</span></p>
@endif

<h2 style="margin:0 0 12px;font-size:19px;color:#111827;">{{ $title }}</h2>
<p style="margin:0 0 20px;color:#374151;">{!! nl2br(e($body)) !!}</p>

@if (count($attachments))
<p style="margin:0 0 6px;font-weight:bold;font-size:14px;">Attachments</p>
<ul style="margin:0 0 20px;padding-left:18px;font-size:14px;">
@foreach ($attachments as $file)
<li><a href="{{ $file['url'] }}" style="color:#3730a3;">{{ $file['name'] }}</a></li>
@endforeach
</ul>
@endif

<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 24px;"><tr>
<td style="background:#3730a3;border-radius:6px;"><a href="{{ $url }}" style="display:inline-block;padding:12px 26px;color:#ffffff;text-decoration:none;font-weight:bold;font-size:14px;">View notice</a></td>
</tr></table>

<p style="margin:0;color:#4b5563;">Regards,<br>{{ $company }}</p>
</td></tr>

<tr><td style="padding:16px 32px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;line-height:1.5;">
If the button does not work, copy and paste this link into your browser:<br>
<a href="{{ $url }}" style="color:#3730a3;word-break:break-all;">{{ $url }}</a>
</td></tr>

</table>
</td></tr>
</table>
</body>
</html>
