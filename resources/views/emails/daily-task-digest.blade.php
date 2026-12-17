<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $emailSubject }}</title>
</head>
<body style="font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#1a1a1a;line-height:1.5;margin:0;padding:24px;background:#f6f8fa;">
    <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #d8dee4;border-radius:8px;padding:24px;">
        <p class="muted" style="margin:0 0 16px;font-size:13px;color:#57606a;"><strong style="color:#1a1a1a;">Subject:</strong> {{ $emailSubject }}</p>

        <img src="{{ $branding->logoUrl() }}" alt="{{ $branding->logoAlt() }}" style="max-height:64px;margin:0 0 16px;display:block;">

        <p style="margin:0 0 12px;">Hello {{ $recipientName }},</p>

        <div style="margin:0 0 20px;">{!! $introHtml !!}</div>

        <p style="margin:0 0 12px;font-weight:600;">{{ $schoolName }} — {{ $digestDate }}</p>

        <table style="width:100%;border-collapse:collapse;font-size:14px;">
            <thead>
                <tr>
                    <th style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;">Task</th>
                    <th style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;">Role</th>
                    <th style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;">Due date</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td style="border-bottom:1px solid #eaeef2;padding:8px 6px;">
                            <a href="{{ $row['url'] }}" style="color:#0b5f8a;">{{ $row['title'] }}</a>
                        </td>
                        <td style="border-bottom:1px solid #eaeef2;padding:8px 6px;">{{ $row['role'] }}</td>
                        <td style="border-bottom:1px solid #eaeef2;padding:8px 6px;">{{ $row['due_date'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p style="margin:24px 0 0;font-size:13px;color:#57606a;">{{ $organizationName }}</p>
    </div>
</body>
</html>