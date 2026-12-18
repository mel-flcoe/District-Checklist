<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $emailSubject }}</title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style type="text/css">
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { -ms-interpolation-mode: bicubic; border: 0; outline: none; text-decoration: none; max-width: 100%; height: auto; }
        table { border-collapse: collapse !important; }
        body { margin: 0 !important; padding: 0 !important; width: 100% !important; }
        @media only screen and (max-width: 620px) {
            .dc-email-shell { width: 100% !important; }
            .dc-email-card { width: 100% !important; }
            .dc-email-pad { padding: 16px 14px !important; }
            .dc-stack-col {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                box-sizing: border-box !important;
            }
            .dc-stack-label {
                display: inline !important;
                font-weight: 700 !important;
                color: #57606a !important;
                font-size: 12px !important;
                text-transform: uppercase !important;
                letter-spacing: 0.02em !important;
                margin-right: 6px !important;
            }
            .dc-task-table thead { display: none !important; }
            .dc-task-table tr {
                display: block !important;
                border-bottom: 1px solid #eaeef2 !important;
                margin: 0 0 12px !important;
                padding: 0 0 12px !important;
            }
            .dc-task-table td {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                border-bottom: none !important;
                padding: 4px 0 !important;
            }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#f6f8fa;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#1a1a1a;line-height:1.5;width:100%;">
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">
        {{ $organizationName }} — {{ $digestDateDisplay }}
    </div>
    <table role="presentation" class="dc-email-shell" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f6f8fa;width:100%;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <!--[if mso]>
                <table role="presentation" width="640" cellpadding="0" cellspacing="0" border="0"><tr><td>
                <![endif]-->
                <table role="presentation" class="dc-email-card" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:640px;width:100%;background:#ffffff;border:1px solid #d8dee4;">
                    <tr>
                        <td class="dc-email-pad" style="padding:24px;">
                            <p style="margin:0 0 16px;font-size:13px;color:#57606a;"><strong style="color:#1a1a1a;">Subject:</strong> {{ $emailSubject }}</p>

                            <img src="{{ $branding->logoUrl() }}" alt="{{ $branding->logoAlt() }}" width="180" style="max-height:64px;max-width:180px;width:auto;height:auto;margin:0 0 16px;display:block;">

                            <p style="margin:0 0 12px;">Hello {{ $recipientName }},</p>

                            <div style="margin:0 0 20px;">{!! $introHtml !!}</div>

                            <p style="margin:0 0 12px;font-weight:600;">{{ $organizationName }} — {{ $digestDateDisplay }}</p>

                            @if ($ownRows !== [])
                                <p style="margin:0 0 8px;font-weight:600;font-size:14px;">Your assigned tasks</p>
                                @include('emails.partials.digest-task-table', ['rows' => $ownRows, 'warningIconUrl' => $warningIconUrl])
                            @endif

                            @if ($schoolStatusRows !== [])
                                <p style="margin:0 0 8px;font-weight:600;font-size:14px;">Open tasks at your school (other roles)</p>
                                @include('emails.partials.digest-task-table', ['rows' => $schoolStatusRows, 'warningIconUrl' => $warningIconUrl])
                            @endif

                            <p style="margin:24px 0 0;font-size:13px;color:#57606a;">{{ $organizationName }}</p>
                        </td>
                    </tr>
                </table>
                <!--[if mso]>
                </td></tr></table>
                <![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
