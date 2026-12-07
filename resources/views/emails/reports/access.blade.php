@php
    $mailMessage = $message ?? null;
    $iconPaths = $iconPaths ?? [];
    $iconSrc = static function (string $key) use ($iconPaths, $mailMessage): string {
        $path = $iconPaths[$key] ?? public_path("images/email/{$key}.png");
        if (is_object($mailMessage) && method_exists($mailMessage, 'embed') && is_file($path)) {
            return (string) $mailMessage->embed($path);
        }

        return asset("images/email/{$key}.png");
    };
@endphp
<!DOCTYPE html>
<html lang="pt-BR" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $subjectLine }}</title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style>
        :root {
            color-scheme: light dark;
            supported-color-schemes: light dark;
        }

        html, body {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            background-color: transparent;
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }

        * {
            box-sizing: border-box;
        }

        table, td {
            mso-table-lspace: 0pt !important;
            mso-table-rspace: 0pt !important;
        }

        img {
            border: 0;
            outline: none;
            text-decoration: none;
            -ms-interpolation-mode: bicubic;
        }

        a[x-apple-data-detectors],
        u + #body a,
        #MessageViewBody a {
            color: inherit !important;
            text-decoration: none !important;
            font-size: inherit !important;
            font-family: inherit !important;
            font-weight: inherit !important;
            line-height: inherit !important;
        }

        @media only screen and (max-width: 600px) {
            .outer-wrap {
                padding: 12px 8px 20px 8px !important;
            }

            .email-header-cell {
                padding: 10px 16px !important;
            }

            .siac-cell {
                padding-left: 14px !important;
            }

            .details-top-cell {
                padding: 16px 16px 14px 16px !important;
            }

            .report-heading {
                font-size: 18px !important;
                line-height: 1.3 !important;
            }

            .date-band-cell {
                padding: 12px 16px 14px 16px !important;
            }

            .date-value {
                font-size: 17px !important;
            }

            .calendar-box {
                width: 33px !important;
                height: 33px !important;
            }

            .email-body-cell {
                padding: 18px 16px 20px 16px !important;
            }

            .access-module-inner {
                padding: 7px !important;
            }

            .feature-cell {
                padding: 0 3px !important;
            }

            .feature-label {
                font-size: 11px !important;
            }

            .email-foot-cell {
                padding: 12px 16px !important;
            }
        }

        @media only screen and (max-width: 520px) {
            .date-cell,
            .status-cell {
                display: block !important;
                width: 100% !important;
                text-align: left !important;
            }

            .status-cell {
                padding-top: 10px !important;
            }

            .interactions-head-cell {
                padding: 9px 11px !important;
            }

            .system-box-cell {
                padding: 10px 11px !important;
            }

            .interactions-title-cell,
            .interactions-count-cell {
                display: block !important;
                width: 100% !important;
                text-align: left !important;
            }

            .interactions-count-cell {
                padding-top: 3px !important;
            }

            .comment-person-cell,
            .comment-time-cell {
                display: block !important;
                width: 100% !important;
                text-align: left !important;
            }

            .comment-time-cell {
                padding-top: 3px !important;
            }
        }

        @media only screen and (max-width: 375px) {
            .outer-wrap {
                padding: 8px 6px 16px 6px !important;
            }

            .email-header-cell {
                padding: 10px 12px !important;
            }

            .consucal-wordmark {
                font-size: 21px !important;
            }

            .siac-wordmark {
                font-size: 19px !important;
            }

            .siac-cell {
                padding-left: 10px !important;
            }

            .details-top-cell,
            .date-band-cell,
            .email-body-cell,
            .email-foot-cell {
                padding-left: 12px !important;
                padding-right: 12px !important;
            }

            .features-table,
            .features-table tbody,
            .features-table tr {
                display: block !important;
                width: 100% !important;
            }

            .features-table tr {
                font-size: 0 !important;
                line-height: 0 !important;
            }

            .feature-cell {
                display: inline-block !important;
                width: 50% !important;
                vertical-align: top !important;
                padding: 10px 6px !important;
                border-left: 0 !important;
            }

            .feature-cell-2,
            .feature-cell-4 {
                border-left: 1px solid #e0e7ed !important;
            }

            .feature-cell-3,
            .feature-cell-4 {
                border-top: 1px solid #e0e7ed !important;
            }
        }

        /* Modo escuro padrão (Apple Mail, iOS Mail, Thunderbird, Webmails modernos) */
        @media (prefers-color-scheme: dark) {
            html, body, .outer-bg, .outer-wrap {
                background-color: transparent !important;
                background-image: none !important;
            }

            .email-card {
                background-color: #242e39 !important;
                background-image: linear-gradient(#242e39, #242e39) !important;
                border-color: #455565 !important;
                color: #dbe4ed !important;
            }

            .email-header-cell {
                background-color: #19394f !important;
                background-image: linear-gradient(#19394f, #19394f) !important;
            }

            .details-top-cell,
            .email-foot-cell {
                background-color: #2b3744 !important;
                background-image: linear-gradient(#2b3744, #2b3744) !important;
                border-color: #455565 !important;
                border-top-color: #455565 !important;
                border-bottom-color: #455565 !important;
            }

            .date-band-cell {
                background-color: #26323f !important;
                background-image: linear-gradient(#26323f, #26323f) !important;
                border-color: #455565 !important;
                border-top-color: #455565 !important;
                border-bottom-color: #455565 !important;
            }

            .email-body-cell {
                background-color: #242e39 !important;
                background-image: linear-gradient(#242e39, #242e39) !important;
            }

            .title-text,
            .report-heading,
            .client-label,
            .date-value {
                color: #e4edf5 !important;
            }

            .body-text {
                color: #dbe4ed !important;
            }

            .muted-text {
                color: #b4c4d3 !important;
            }

            .client-accent {
                border-left-color: #8ab2ce !important;
            }

            .calendar-box {
                background-color: #3a4b5b !important;
                background-image: linear-gradient(#3a4b5b, #3a4b5b) !important;
            }

            .status-new {
                background-color: #254b3b !important;
                background-image: linear-gradient(#254b3b, #254b3b) !important;
            }

            .status-new .status-text {
                color: #b8e6ca !important;
            }

            .status-resend {
                background-color: #304a63 !important;
                background-image: linear-gradient(#304a63, #304a63) !important;
            }

            .status-resend .status-text {
                color: #c1def5 !important;
            }

            .status-comment {
                background-color: #564526 !important;
                background-image: linear-gradient(#564526, #564526) !important;
            }

            .status-comment .status-text {
                color: #f5db9f !important;
            }

            .access-module {
                background-color: #242e39 !important;
                background-image: linear-gradient(#242e39, #242e39) !important;
                border-color: #4b5d6e !important;
            }

            .access-btn-cell {
                background-color: #285574 !important;
                background-image: linear-gradient(#285574, #285574) !important;
            }

            .features-wrap,
            .feature-cell,
            .system-box-cell {
                border-color: #455565 !important;
                border-top-color: #455565 !important;
                border-left-color: #455565 !important;
            }

            .feature-label {
                color: #a7c3d9 !important;
            }

            .interactions-box {
                border-color: #455565 !important;
            }

            .interactions-head-cell {
                background-color: #334454 !important;
                background-image: linear-gradient(#334454, #334454) !important;
            }

            .light-img {
                display: none !important;
                max-height: 0 !important;
                overflow: hidden !important;
            }

            .dark-img {
                display: block !important;
                max-height: none !important;
                overflow: visible !important;
            }
        }

        /* Modo escuro Outlook Web / Novo Outlook / Outlook.com / Outlook Mobile */
        [data-ogsb] .outer-bg,
        [data-ogsb] .outer-wrap,
        .outer-bg[data-ogsb],
        .outer-wrap[data-ogsb] {
            background-color: transparent !important;
            background-image: none !important;
        }

        [data-ogsb] .email-card,
        .email-card[data-ogsb] {
            background-color: #242e39 !important;
            background-image: linear-gradient(#242e39, #242e39) !important;
            border-color: #455565 !important;
            color: #dbe4ed !important;
        }

        [data-ogsb] .email-header-cell,
        .email-header-cell[data-ogsb] {
            background-color: #19394f !important;
            background-image: linear-gradient(#19394f, #19394f) !important;
        }

        [data-ogsb] .details-top-cell,
        .details-top-cell[data-ogsb],
        [data-ogsb] .email-foot-cell,
        .email-foot-cell[data-ogsb] {
            background-color: #2b3744 !important;
            background-image: linear-gradient(#2b3744, #2b3744) !important;
            border-color: #455565 !important;
            border-top-color: #455565 !important;
            border-bottom-color: #455565 !important;
        }

        [data-ogsb] .date-band-cell,
        .date-band-cell[data-ogsb] {
            background-color: #26323f !important;
            background-image: linear-gradient(#26323f, #26323f) !important;
            border-color: #455565 !important;
            border-top-color: #455565 !important;
            border-bottom-color: #455565 !important;
        }

        [data-ogsb] .email-body-cell,
        .email-body-cell[data-ogsb] {
            background-color: #242e39 !important;
            background-image: linear-gradient(#242e39, #242e39) !important;
        }

        [data-ogsb] .title-text,
        [data-ogsc] .title-text,
        .title-text[data-ogsc],
        [data-ogsb] .report-heading,
        [data-ogsc] .report-heading,
        .report-heading[data-ogsc],
        [data-ogsb] .client-label,
        [data-ogsc] .client-label,
        .client-label[data-ogsc],
        [data-ogsb] .date-value,
        [data-ogsc] .date-value,
        .date-value[data-ogsc] {
            color: #e4edf5 !important;
        }

        [data-ogsb] .body-text,
        [data-ogsc] .body-text,
        .body-text[data-ogsc] {
            color: #dbe4ed !important;
        }

        [data-ogsb] .muted-text,
        [data-ogsc] .muted-text,
        .muted-text[data-ogsc] {
            color: #b4c4d3 !important;
        }

        [data-ogsb] .client-accent,
        [data-ogsc] .client-accent,
        .client-accent[data-ogsb],
        .client-accent[data-ogsc] {
            border-left-color: #8ab2ce !important;
        }

        [data-ogsb] .calendar-box,
        .calendar-box[data-ogsb] {
            background-color: #3a4b5b !important;
            background-image: linear-gradient(#3a4b5b, #3a4b5b) !important;
        }

        [data-ogsb] .status-new,
        .status-new[data-ogsb] {
            background-color: #254b3b !important;
            background-image: linear-gradient(#254b3b, #254b3b) !important;
        }

        [data-ogsb] .status-new .status-text,
        [data-ogsc] .status-new .status-text {
            color: #b8e6ca !important;
        }

        [data-ogsb] .status-resend,
        .status-resend[data-ogsb] {
            background-color: #304a63 !important;
            background-image: linear-gradient(#304a63, #304a63) !important;
        }

        [data-ogsb] .status-resend .status-text,
        [data-ogsc] .status-resend .status-text {
            color: #c1def5 !important;
        }

        [data-ogsb] .status-comment,
        .status-comment[data-ogsb] {
            background-color: #564526 !important;
            background-image: linear-gradient(#564526, #564526) !important;
        }

        [data-ogsb] .status-comment .status-text,
        [data-ogsc] .status-comment .status-text {
            color: #f5db9f !important;
        }

        [data-ogsb] .access-module,
        .access-module[data-ogsb] {
            background-color: #242e39 !important;
            background-image: linear-gradient(#242e39, #242e39) !important;
            border-color: #4b5d6e !important;
        }

        [data-ogsb] .access-btn-cell,
        .access-btn-cell[data-ogsb] {
            background-color: #285574 !important;
            background-image: linear-gradient(#285574, #285574) !important;
        }

        [data-ogsb] .features-wrap,
        [data-ogsb] .feature-cell,
        [data-ogsb] .system-box-cell,
        .features-wrap[data-ogsb],
        .feature-cell[data-ogsb],
        .system-box-cell[data-ogsb] {
            border-color: #455565 !important;
            border-top-color: #455565 !important;
            border-left-color: #455565 !important;
        }

        [data-ogsb] .feature-label,
        [data-ogsc] .feature-label,
        .feature-label[data-ogsc] {
            color: #a7c3d9 !important;
        }

        [data-ogsb] .interactions-box,
        .interactions-box[data-ogsb] {
            border-color: #455565 !important;
        }

        [data-ogsb] .interactions-head-cell,
        .interactions-head-cell[data-ogsb] {
            background-color: #334454 !important;
            background-image: linear-gradient(#334454, #334454) !important;
        }

        [data-ogsb] .light-img,
        [data-ogsc] .light-img {
            display: none !important;
            max-height: 0 !important;
            overflow: hidden !important;
        }

        [data-ogsb] .dark-img,
        [data-ogsc] .dark-img {
            display: block !important;
            max-height: none !important;
            overflow: visible !important;
        }
    </style>
</head>
<body id="body" class="outer-bg" style="margin:0;padding:0;background-color:transparent;font-family:'Segoe UI',Arial,sans-serif;color:#334155;-webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="outer-bg" style="width:100%;background-color:transparent;border-collapse:collapse;">
        <tr>
            <td align="center" class="outer-wrap" style="padding:24px 12px 34px 12px;background-color:transparent;">
                <!--[if mso]>
                <table role="presentation" align="center" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;">
                    <tr>
                        <td>
                <![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="email-card" style="width:100%;max-width:600px;background-color:#ffffff;border:1px solid #dce4eb;border-radius:7px;border-collapse:separate;border-spacing:0;overflow:hidden;color:#334155;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;line-height:1.5;">
                    <!-- Cabeçalho institucional -->
                    <tr>
                        <td class="email-header-cell" style="background-color:#19394f;background-image:linear-gradient(#19394f,#19394f);color:#ffffff;padding:12px 24px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                <tr>
                                    <td align="left" valign="middle" class="consucal-wordmark" style="font-family:'Segoe UI',Arial,sans-serif;font-size:24px;font-weight:600;letter-spacing:0.25px;color:#ffffff;line-height:1.15;white-space:nowrap;">
                                        CONSUCAL
                                    </td>
                                    <td align="right" valign="middle">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="right" style="border-collapse:collapse;">
                                            <tr>
                                                <td class="siac-cell" align="left" valign="middle" style="border-left:1px solid #536f82;padding-left:20px;text-align:left;line-height:1.05;">
                                                    <div class="siac-wordmark" style="font-family:'Segoe UI',Arial,sans-serif;font-size:22px;font-weight:700;color:#ffffff;line-height:1.05;">SIAC</div>
                                                    <div style="font-family:'Segoe UI',Arial,sans-serif;font-size:11px;font-weight:400;color:#b7cbd9;line-height:1.2;margin-top:2px;">Relatórios</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Identificação do relatório e cliente -->
                    <tr>
                        <td class="details-top-cell" style="background-color:#f5f7f9;padding:18px 24px 14px 24px;">
                            <h2 class="report-heading" style="margin:0 0 12px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:20px;font-weight:600;line-height:1.25;color:#19394f;overflow-wrap:break-word;">
                                {{ $reportTitle }}
                            </h2>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                <tr>
                                    <td class="client-accent" valign="middle" style="border-left:3px solid #19394f;padding:2px 0 2px 10px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                            <tr>
                                                <td width="31" valign="middle" style="width:31px;padding:0 9px 0 0;vertical-align:middle;">
                                                    <img class="light-img" src="{{ $iconSrc('industry') }}" width="22" height="22" alt="" style="display:block;border:0;width:22px;height:22px;">
                                                    <!--[if !mso]><!-->
                                                    <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                        <img src="{{ $iconSrc('industry-dark') }}" width="22" height="22" alt="" style="display:block;border:0;width:22px;height:22px;">
                                                    </div>
                                                    <!--<![endif]-->
                                                </td>
                                                <td valign="middle" class="client-label" style="font-family:'Segoe UI',Arial,sans-serif;font-size:16px;font-weight:600;line-height:1.35;color:#19394f;overflow-wrap:break-word;">
                                                    {{ $clientBodyLabel }}
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Faixa de data de referência e modalidade -->
                    <tr>
                        <td class="date-band-cell" style="background-color:#eef2f6;border-top:1px solid #dce4eb;border-bottom:1px solid #dce4eb;padding:12px 24px 16px 24px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                <tr>
                                    <td class="date-cell" align="left" valign="middle">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
                                            <tr>
                                                <td valign="middle" style="padding:0 11px 0 0;">
                                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="calendar-box" style="width:36px;height:36px;background-color:#e7edf2;border-radius:6px;border-collapse:separate;">
                                                        <tr>
                                                            <td align="center" valign="middle" style="width:36px;height:36px;text-align:center;vertical-align:middle;">
                                                                <img class="light-img" src="{{ $iconSrc('calendar') }}" width="22" height="22" alt="" style="display:block;border:0;width:22px;height:22px;margin:0 auto;">
                                                                <!--[if !mso]><!-->
                                                                <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                                    <img src="{{ $iconSrc('calendar-dark') }}" width="22" height="22" alt="" style="display:block;border:0;width:22px;height:22px;margin:0 auto;">
                                                                </div>
                                                                <!--<![endif]-->
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </td>
                                                <td valign="middle" style="text-align:left;">
                                                    <div class="muted-text" style="font-family:'Segoe UI',Arial,sans-serif;font-size:11px;line-height:1.25;color:#64748b;">
                                                        Data de referência
                                                    </div>
                                                    <div class="date-value" style="font-family:'Segoe UI',Arial,sans-serif;font-size:19px;font-weight:700;line-height:1.25;color:#19394f;">
                                                        {{ $dateReference }}
                                                    </div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td class="status-cell" align="right" valign="middle">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="status-pill status-{{ $emailType }}" style="display:inline-table;background-color:{{ $statusColors['background'] }};border-radius:4px;border-collapse:separate;">
                                            <tr>
                                                <td valign="middle" style="padding:4px 0 4px 9px;vertical-align:middle;">
                                                    <img class="light-img" src="{{ $iconSrc($statusIcon) }}" width="15" height="15" alt="" style="display:block;border:0;width:15px;height:15px;">
                                                    <!--[if !mso]><!-->
                                                    <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                        <img src="{{ $iconSrc($statusIcon.'-dark') }}" width="15" height="15" alt="" style="display:block;border:0;width:15px;height:15px;">
                                                    </div>
                                                    <!--<![endif]-->
                                                </td>
                                                <td valign="middle" class="status-text" style="padding:4px 9px 4px 6px;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:600;line-height:1.25;color:{{ $statusColors['color'] }};white-space:nowrap;">
                                                    {{ $statusLabel }}
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Corpo principal -->
                    <tr>
                        <td class="email-body-cell" style="background-color:#ffffff;padding:21px 24px 20px 24px;">
                            <p class="body-text" style="margin:0 0 14px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;line-height:1.5;color:#334155;">
                                Olá, {{ $recipientFirstName }}.
                            </p>
                            <p class="body-text" style="margin:0 0 14px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;line-height:1.5;color:#334155;">
                                {{ $bodyIntro }}
                            </p>

                            @if ($emailType === 'comment' && $interactionGroups !== [])
                                <!-- Bloco de comentários -->
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="interactions-box" style="width:100%;border:1px solid #d3dfe7;border-radius:7px;border-collapse:separate;border-spacing:0;overflow:hidden;margin:18px 0 0 0;">
                                    <tr>
                                        <td class="interactions-head-cell" style="background-color:#edf2f6;padding:10px 13px;">
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                                <tr>
                                                    <td class="interactions-title-cell" align="left" valign="middle">
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
                                                            <tr>
                                                                <td valign="middle" style="padding:0 8px 0 0;">
                                                                    <img class="light-img" src="{{ $iconSrc('comments-head') }}" width="15" height="15" alt="" style="display:block;border:0;width:15px;height:15px;">
                                                                    <!--[if !mso]><!-->
                                                                    <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                                        <img src="{{ $iconSrc('comments-head-dark') }}" width="15" height="15" alt="" style="display:block;border:0;width:15px;height:15px;">
                                                                    </div>
                                                                    <!--<![endif]-->
                                                                </td>
                                                                <td valign="middle" class="title-text" style="font-family:'Segoe UI',Arial,sans-serif;font-size:14px;font-weight:600;line-height:1.3;color:#19394f;">
                                                                    Novos comentários
                                                                </td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                    <td class="interactions-count-cell muted-text" align="right" valign="middle" style="font-family:'Segoe UI',Arial,sans-serif;font-size:11px;font-weight:400;line-height:1.3;color:#526677;white-space:nowrap;">
                                                        {{ $interactionSummary }}
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>

                                    @foreach ($interactionGroups as $group)
                                        <tr>
                                            <td class="system-box-cell" style="padding:10px 13px;{{ $loop->first ? '' : 'border-top:1px solid #dce4eb;' }}">
                                                <h3 class="title-text" style="margin:0 0 7px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;font-weight:600;line-height:1.3;color:#19394f;overflow-wrap:break-word;">
                                                    {{ $group['system'] }}
                                                </h3>

                                                @foreach ($group['comments'] as $comment)
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                                        <tr>
                                                            <td width="24" valign="top" style="width:24px;padding:6px 9px 5px 0;vertical-align:top;">
                                                                <img class="light-img" src="{{ $iconSrc('user') }}" width="15" height="15" alt="" style="display:block;border:0;width:15px;height:15px;">
                                                                <!--[if !mso]><!-->
                                                                <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                                    <img src="{{ $iconSrc('user-dark') }}" width="15" height="15" alt="" style="display:block;border:0;width:15px;height:15px;">
                                                                </div>
                                                                <!--<![endif]-->
                                                            </td>
                                                            <td valign="top" style="padding:5px 0;vertical-align:top;">
                                                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                                                    <tr>
                                                                        <td class="comment-person-cell" align="left" valign="middle" style="padding:0 8px 0 0;">
                                                                            <div class="body-text" style="font-family:'Segoe UI',Arial,sans-serif;font-size:13px;font-weight:400;line-height:1.3;color:#334155;overflow-wrap:anywhere;">
                                                                                {{ $comment['author'] }}
                                                                            </div>
                                                                            @if ($comment['organization'] !== '')
                                                                                <div class="muted-text" style="font-family:'Segoe UI',Arial,sans-serif;font-size:11px;line-height:1.3;color:#64748b;margin-top:2px;overflow-wrap:anywhere;">
                                                                                    {{ $comment['organization'] }}
                                                                                </div>
                                                                            @endif
                                                                        </td>
                                                                        @if ($comment['formatted_at'] !== '')
                                                                            <td class="comment-time-cell muted-text" align="right" valign="middle" style="font-family:'Segoe UI',Arial,sans-serif;font-size:11px;line-height:1.3;color:#64748b;white-space:nowrap;">
                                                                                {{ $comment['formatted_at'] }}
                                                                            </td>
                                                                        @endif
                                                                    </tr>
                                                                </table>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            <!-- Módulo de acesso -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="access-module" style="width:100%;border:1px solid #d3dfe7;border-radius:8px;border-collapse:separate;border-spacing:0;background-color:#ffffff;margin:19px 0 20px 0;">
                                <tr>
                                    <td class="access-module-inner" style="padding:9px;">
                                        <!-- Botão único de acesso -->
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;margin:0 0 9px 0;">
                                            <tr>
                                                <td class="access-btn-cell" style="background-color:#19394f;background-image:linear-gradient(#19394f,#19394f);border-radius:5px;">
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                                        <tr>
                                                            <td width="47" align="left" valign="middle" style="width:47px;padding:11px 12px 11px 14px;">
                                                                <a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer" style="display:block;text-decoration:none;border:0;">
                                                                    <img src="{{ $iconSrc('document-white') }}" width="21" height="21" alt="" style="display:block;border:0;width:21px;height:21px;">
                                                                </a>
                                                            </td>
                                                            <td align="left" valign="middle" style="padding:0;">
                                                                <a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer" style="display:block;padding:11px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;font-weight:600;line-height:22px;color:#ffffff;text-decoration:none;">
                                                                    Acessar relatório
                                                                </a>
                                                            </td>
                                                            <td width="47" align="right" valign="middle" style="width:47px;padding:11px 14px 11px 12px;">
                                                                <a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer" style="display:block;text-decoration:none;border:0;">
                                                                    <img src="{{ $iconSrc('arrow-white') }}" width="21" height="21" alt="" style="display:block;border:0;width:21px;height:21px;margin-left:auto;">
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                        </table>

                                        <!-- Faixa informativa de funcionalidades (não clicável) -->
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="features-wrap" style="width:100%;border-top:1px solid #e5ebef;border-collapse:collapse;">
                                            <tr>
                                                <td style="padding:13px 0 7px 0;">
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="features-table" style="width:100%;table-layout:fixed;border-collapse:collapse;">
                                                        <tr>
                                                            <td width="25%" align="center" valign="top" class="feature-cell feature-cell-1" style="width:25%;padding:0 4px;text-align:center;vertical-align:top;">
                                                                <img class="light-img" src="{{ $iconSrc('feature-results') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                <!--[if !mso]><!-->
                                                                <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                                    <img src="{{ $iconSrc('feature-results-dark') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                </div>
                                                                <!--<![endif]-->
                                                                <span class="feature-label" style="display:block;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:600;line-height:1.3;color:#526f84;overflow-wrap:break-word;">Resultados</span>
                                                            </td>
                                                            <td width="25%" align="center" valign="top" class="feature-cell feature-cell-2" style="width:25%;padding:0 4px;text-align:center;vertical-align:top;border-left:1px solid #e0e7ed;">
                                                                <img class="light-img" src="{{ $iconSrc('feature-charts') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                <!--[if !mso]><!-->
                                                                <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                                    <img src="{{ $iconSrc('feature-charts-dark') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                </div>
                                                                <!--<![endif]-->
                                                                <span class="feature-label" style="display:block;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:600;line-height:1.3;color:#526f84;overflow-wrap:break-word;">Gráficos</span>
                                                            </td>
                                                            <td width="25%" align="center" valign="top" class="feature-cell feature-cell-3" style="width:25%;padding:0 4px;text-align:center;vertical-align:top;border-left:1px solid #e0e7ed;">
                                                                <img class="light-img" src="{{ $iconSrc('feature-evaluation') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                <!--[if !mso]><!-->
                                                                <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                                    <img src="{{ $iconSrc('feature-evaluation-dark') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                </div>
                                                                <!--<![endif]-->
                                                                <span class="feature-label" style="display:block;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:600;line-height:1.3;color:#526f84;overflow-wrap:break-word;">Avaliação Técnica</span>
                                                            </td>
                                                            <td width="25%" align="center" valign="top" class="feature-cell feature-cell-4" style="width:25%;padding:0 4px;text-align:center;vertical-align:top;border-left:1px solid #e0e7ed;">
                                                                <img class="light-img" src="{{ $iconSrc('feature-interactions') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                <!--[if !mso]><!-->
                                                                <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                                                    <img src="{{ $iconSrc('feature-interactions-dark') }}" width="24" height="24" alt="" style="display:block;border:0;width:24px;height:24px;margin:0 auto 6px auto;">
                                                                </div>
                                                                <!--<![endif]-->
                                                                <span class="feature-label" style="display:block;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:600;line-height:1.3;color:#526f84;overflow-wrap:break-word;">Interações</span>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- Encerramento e assinatura -->
                            <p class="body-text" style="margin:0 0 10px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;line-height:1.5;color:#334155;">
                                Permanecemos à disposição para esclarecimentos.
                            </p>
                            <div class="title-text" style="margin:2px 0 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;font-weight:600;line-height:1.4;color:#19394f;">
                                Equipe Técnica Consucal
                            </div>
                        </td>
                    </tr>

                    <!-- Rodapé -->
                    <tr>
                        <td class="email-foot-cell" align="center" style="background-color:#f5f7f9;border-top:1px solid #dce4eb;padding:13px 24px 14px 24px;text-align:center;">
                            <table role="presentation" align="center" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto 5px auto;border-collapse:collapse;">
                                <tr>
                                    <td valign="middle" style="padding:0 6px 0 0;">
                                        <img class="light-img" src="{{ $iconSrc('shield') }}" width="14" height="14" alt="" style="display:block;border:0;width:14px;height:14px;">
                                        <!--[if !mso]><!-->
                                        <div class="dark-img" style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:0;line-height:0;">
                                            <img src="{{ $iconSrc('shield-dark') }}" width="14" height="14" alt="" style="display:block;border:0;width:14px;height:14px;">
                                        </div>
                                        <!--<![endif]-->
                                    </td>
                                    <td valign="middle" class="muted-text" style="font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:700;line-height:1.3;color:#64748b;">
                                        Consucal · SIAC
                                    </td>
                                </tr>
                            </table>
                            <p class="muted-text" style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:11px;line-height:1.45;color:#64748b;">
                                O link de acesso ao relatório é exclusivo do destinatário e não deve ser compartilhado.
                            </p>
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
