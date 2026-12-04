<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f6f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f4f6f8;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:580px;background-color:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
                    <!-- Header -->
                    <tr>
                        <td style="background-color:#164a6c;background:linear-gradient(135deg,#164a6c 0%,#246d91 100%);padding:26px 32px;">
                            <p style="margin:0 0 6px 0;font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#bae6fd;">
                                {{ $appName }}
                            </p>
                            <h1 style="margin:0;font-size:20px;line-height:1.3;font-weight:600;color:#ffffff;">
                                Convite de acesso
                            </h1>
                            <p style="margin:6px 0 0 0;font-size:13px;color:#e0f2fe;">
                                {{ $teamName }}
                            </p>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:28px 32px 24px 32px;">
                            <p style="margin:0 0 14px 0;font-size:15px;line-height:1.6;color:#0f172a;">
                                Olá!
                            </p>

                            <p style="margin:0 0 20px 0;font-size:14px;line-height:1.6;color:#475569;">
                                <strong>{{ $inviterName }}</strong> convidou você para participar da unidade <strong>{{ $teamName }}</strong> no <strong>{{ $appName }}</strong>.
                                @if ($hasExistingAccount)
                                    Acesse pelo botão abaixo para entrar e aceitar o convite.
                                @else
                                    Acesse pelo botão abaixo para definir sua senha e entrar automaticamente no sistema.
                                @endif
                            </p>

                            <!-- Summary Card -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:14px 18px;">
                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                <td style="padding:3px 0;font-size:12px;color:#64748b;width:42%;">Unidade / Cliente</td>
                                                <td style="padding:3px 0;font-size:13px;font-weight:600;color:#0f172a;">{{ $teamName }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding:3px 0;font-size:12px;color:#64748b;">Função</td>
                                                <td style="padding:3px 0;font-size:13px;font-weight:600;color:#0f172a;">{{ $roleLabel }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding:3px 0;font-size:12px;color:#64748b;">Convidado por</td>
                                                <td style="padding:3px 0;font-size:13px;font-weight:600;color:#0f172a;">{{ $inviterName }}</td>
                                            </tr>
                                            @if ($expiresAt)
                                                <tr>
                                                    <td style="padding:3px 0;font-size:12px;color:#64748b;">Validade do convite</td>
                                                    <td style="padding:3px 0;font-size:13px;font-weight:600;color:#0f172a;">{{ $expiresAt }}</td>
                                                </tr>
                                            @endif
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- CTA Button -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:6px 0 22px 0;">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer" style="display:inline-block;background-color:#164a6c;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:12px 28px;border-radius:8px;">
                                            {{ $actionLabel }}
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 12px 0;font-size:12px;line-height:1.5;color:#64748b;">
                                Este convite é individual e vinculado ao e-mail <strong>{{ $invitedEmail }}</strong>. Caso não tenha solicitado acesso, você pode ignorar esta mensagem.
                            </p>

                            <p style="margin:0;font-size:11px;line-height:1.5;color:#94a3b8;word-break:break-all;">
                                Se o botão acima não funcionar, copie e cole este endereço no navegador:<br>
                                <a href="{{ $actionUrl }}" style="color:#164a6c;text-decoration:underline;">{{ $actionUrl }}</a>
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:14px 32px;text-align:center;">
                            <p style="margin:0;font-size:11px;color:#94a3b8;">
                                Enviado automaticamente por {{ $appName }} · {{ $teamName }}
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
