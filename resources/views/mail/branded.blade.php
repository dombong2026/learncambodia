<!doctype html>
<html lang="{{ $locale }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $subject }}</title></head>
<body style="margin:0;padding:0;background:#eef2f7;color:#14233d;font-family:Arial,'Noto Sans Khmer','Noto Sans SC',sans-serif;font-size:16px;line-height:1.65;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef2f7;">
<tr><td align="center" style="padding:24px 12px;">
<!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;color:#14233d;border:1px solid #dce4ef;border-radius:12px;overflow:hidden;">
<tr><td align="center" bgcolor="#ffffff" style="padding:28px 24px;color:#14233d;background:#ffffff;border-bottom:3px solid #e5a312;">
@if($logo)<img src="{{ $logo }}" width="224" alt="{{ $brand }}" style="display:block;width:224px;max-width:100%;height:auto;margin:0 auto 12px;border:0;">@else<strong style="font-size:24px;color:#122c57;">{{ $brand }}</strong>@endif
<div style="font-size:20px;color:#14233d;">{!! $header !!}</div>
</td></tr>
<tr><td bgcolor="#ffffff" style="padding:28px 26px;color:#14233d;background:#ffffff;overflow-wrap:anywhere;">{!! $body !!}
@if(!empty($action_url))
<table role="presentation" cellspacing="0" cellpadding="0" align="center" style="margin:24px auto;"><tr><td bgcolor="#174581" style="border-radius:8px;"><a href="{{ $action_url }}" style="display:inline-block;padding:13px 22px;color:#ffffff;text-decoration:none;font-weight:bold;">{{ $action_label }}</a></td></tr></table>
@endif
</td></tr>
<tr><td align="center" bgcolor="#f3f6fa" style="padding:22px 20px;color:#475569;font-size:13px;background:#f3f6fa;">
{!! $footer !!}
<table role="presentation" cellspacing="0" cellpadding="0" align="center" width="100%" style="max-width:320px;margin:12px auto 0;">
<tr>
@foreach($navigation as $link)
<td align="center" width="33%" style="padding:6px 4px;vertical-align:top;">
    <a href="{{ $link['url'] }}" style="display:block;color:#174581;text-decoration:none;font-size:12px;font-weight:bold;">
        <img src="{{ $website }}/brand/mail-icons/{{ $link['icon'] }}.png" width="20" height="20" alt="" style="display:block;border:0;margin:0 auto 5px;width:20px;height:20px;">{{ $link['label'] }}
    </a>
</td>
@endforeach
</tr>
</table>
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body></html>
