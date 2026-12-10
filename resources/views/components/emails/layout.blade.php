@props([
    'title' => 'ARUS',
    'preheader' => '',
    'heading' => 'ARUS Manajemen Keuangan',
    'footerNote' => null,
])

<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $title }}</title>
    <style>
        :root {
            color-scheme: light dark;
            supported-color-schemes: light dark;
        }
        body, table, td, a {
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }
        table, td {
            mso-table-lspace: 0pt;
            mso-table-rspace: 0pt;
        }
        img {
            -ms-interpolation-mode: bicubic;
            border: 0;
            height: auto;
            outline: none;
            text-decoration: none;
        }
        body {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            background-color: #EAF2F8;
            color: #17212D;
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }
        a[x-apple-data-detectors] {
            color: inherit !important;
            text-decoration: none !important;
            font-size: inherit !important;
            font-family: inherit !important;
            font-weight: inherit !important;
            line-height: inherit !important;
        }
        @media only screen and (max-width: 600px) {
            .email-outer-pad {
                padding: 16px 10px !important;
            }
            .email-header-pad {
                padding: 20px 20px 18px 20px !important;
            }
            .email-content-pad {
                padding: 22px 20px 20px 20px !important;
            }
            .email-footer-pad {
                padding: 16px 20px !important;
            }
            .email-heading {
                font-size: 19px !important;
            }
            .otp-code-text {
                font-size: 28px !important;
                letter-spacing: 6px !important;
                padding-left: 6px !important;
            }
            .email-cta-btn {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                text-align: center !important;
            }
            .details-cell-label,
            .details-cell-value {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                text-align: left !important;
                padding-left: 14px !important;
                padding-right: 14px !important;
            }
            .details-cell-label {
                padding-top: 10px !important;
                padding-bottom: 2px !important;
                border-bottom: none !important;
            }
            .details-cell-value {
                padding-top: 2px !important;
                padding-bottom: 10px !important;
            }
        }
        @media (prefers-color-scheme: dark) {
            body,
            .email-canvas {
                background-color: #0E1621 !important;
            }
            .email-card {
                background-color: #172331 !important;
                border-color: #26384D !important;
            }
            .email-header {
                background-color: #1E334A !important;
            }
            .email-accent-bar {
                background-color: #3B82F6 !important;
            }
            .email-heading-text {
                color: #F1F5F9 !important;
            }
            .email-body-text {
                color: #CBD5E1 !important;
            }
            .email-muted-text {
                color: #94A3B8 !important;
            }
            .email-box {
                background-color: #1C2C3D !important;
                border-color: #2B4158 !important;
                color: #F1F5F9 !important;
            }
            .email-table-wrap {
                background-color: #172331 !important;
                border-color: #26384D !important;
            }
            .email-row-border {
                border-color: #26384D !important;
            }
            .email-accent-text {
                color: #93C5FD !important;
            }
            .email-cta-btn {
                background-color: #2563EB !important;
                color: #FFFFFF !important;
            }
            .email-footer {
                background-color: #131E2B !important;
                border-color: #26384D !important;
            }
            .email-warning-box {
                background-color: #2A2112 !important;
                border-color: #78350F !important;
                color: #FDE68A !important;
            }
            .email-info-box {
                background-color: #1C2C3D !important;
                border-color: #2B4158 !important;
                color: #CBD5E1 !important;
            }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#EAF2F8;color:#17212D;font-family:'DM Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    @if ($preheader !== '')
        <div style="display:none;font-size:1px;color:#EAF2F8;line-height:1px;max-height:0px;max-width:0px;opacity:0;overflow:hidden;mso-hide:all;">
            {{ $preheader }}
        </div>
        <div style="display:none;max-height:0px;overflow:hidden;mso-hide:all;">
            &nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
        </div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#EAF2F8" class="email-canvas" style="width:100%;background-color:#EAF2F8;">
        <tr>
            <td align="center" class="email-outer-pad" style="padding:28px 16px;">
                <!--[if mso]>
                <table role="presentation" align="center" width="580" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                        <td>
                <![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="email-card" style="max-width:580px;width:100%;margin:0 auto;background-color:#FFFFFF;border:1px solid #C8D7E5;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td class="email-header email-header-pad" bgcolor="#0B4A8B" style="background-color:#0B4A8B;padding:24px 28px 22px 28px;text-align:left;">
                            <div style="font-size:13px;font-weight:800;letter-spacing:2px;color:#DBEAFE;text-transform:uppercase;line-height:1.2;">
                                ARUS
                            </div>
                            <h1 class="email-heading" style="margin:8px 0 0 0;font-size:21px;line-height:1.3;font-weight:700;color:#FFFFFF;letter-spacing:-0.01em;">
                                {{ $heading }}
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-accent-bar" bgcolor="#3B82F6" height="3" style="background-color:#3B82F6;height:3px;line-height:3px;font-size:1px;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td class="email-content-pad email-body-text" style="padding:28px 28px 26px 28px;font-size:14px;line-height:1.65;color:#334155;text-align:left;">
                            {{ $slot }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-footer email-footer-pad email-muted-text" bgcolor="#F7FAFC" style="background-color:#F7FAFC;border-top:1px solid #E2EDF6;padding:18px 28px;text-align:center;font-size:12px;line-height:1.55;color:#526070;">
                            @if ($footerNote)
                                <div style="margin:0 0 6px 0;">{{ $footerNote }}</div>
                            @endif
                            @if (isset($footerActions))
                                <div style="margin:0 0 8px 0;">{{ $footerActions }}</div>
                            @endif
                            <div style="margin:0;">
                                &copy; {{ date('Y') }} ARUS. Ruang Pencatatan Keuangan Terarah.
                            </div>
                        </td>
                    </tr>
                </table>
                <!--[if mso]>
                        </td>
                    </tr>
                </table>
                <![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
