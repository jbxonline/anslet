<!doctype html>
<html lang="en">
<body style="margin:0;font:16px/1.55 Arial,sans-serif;color:#213045">
<div style="max-width:600px;margin:auto;padding:24px">
    <div style="color:#5b677a;border-bottom:1px solid #d6dce3;padding-bottom:12px;font-size:14px">{{ $marker }}</div>
    <h1 style="font-size:21px;line-height:1.3;margin-top:24px">{{ $title }}</h1>
    <p>{{ $heading }}</p>
    {{ $html }}
    <p style="margin-top:28px"><a href="{{ $url }}" style="color:#1658b7">View ticket</a></p>
    <p style="font-size:13px;color:#5b677a">Reply above the line to add a message. Attachments are skipped. Replying to a closed ticket reopens it and shares the conversation with all support agents.</p>
</div>
</body>
</html>
