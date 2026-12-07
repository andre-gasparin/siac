CONSUCAL · SIAC | Relatórios

{{ $reportTitle }}
{{ $clientBodyLabel }}
Data de referência: {{ $dateReference }}
Tipo de envio: {{ $statusLabel }}

Olá, {{ $recipientFirstName }}.

{{ $bodyIntro }}
@if ($emailType === 'comment' && $interactionGroups !== [])

Novos comentários ({{ $interactionSummary }})
@foreach ($interactionGroups as $group)

{{ $group['system'] }}
@foreach ($group['comments'] as $comment)
- {{ $comment['author'] }}@if ($comment['organization'] !== '') ({{ $comment['organization'] }})@endif @if ($comment['formatted_at'] !== '')— {{ $comment['formatted_at'] }}@endif
@endforeach
@endforeach
@endif

Acessar relatório:
{{ $actionUrl }}

Resultados · Gráficos · Avaliação Técnica · Interações

Permanecemos à disposição para esclarecimentos.
Equipe Técnica Consucal

---
Consucal · SIAC
O link de acesso ao relatório é exclusivo do destinatário e não deve ser compartilhado.
