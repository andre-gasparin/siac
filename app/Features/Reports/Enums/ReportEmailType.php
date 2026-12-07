<?php

namespace App\Features\Reports\Enums;

enum ReportEmailType: string
{
    case NewReport = 'new';
    case Resend = 'resend';
    case Comment = 'comment';

    public static function fromDeliveryType(string $deliveryType, bool $hasInteractions = false): self
    {
        return match ($deliveryType) {
            'interactions', 'comment' => self::Comment,
            'resend_all', 'resend_individual', 'resend' => self::Resend,
            default => $hasInteractions ? self::Comment : self::NewReport,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NewReport => 'Novo relatório',
            self::Resend => 'Reenvio de relatório',
            self::Comment => 'Relatório comentado',
        };
    }

    public function bodyIntro(): string
    {
        return match ($this) {
            self::NewReport => 'Segue o relatório referente à data indicada acima, contemplando os resultados de monitoramento, a avaliação das condições de controle químico e as respectivas recomendações técnicas da Consucal.',
            self::Resend => 'Segue novamente o acesso ao relatório referente à data indicada acima, contemplando os resultados de monitoramento, a avaliação das condições de controle químico e as respectivas recomendações técnicas da Consucal.',
            self::Comment => 'Foram registrados novos comentários no relatório referente à data indicada acima, conforme identificação dos sistemas e usuários abaixo.',
        };
    }

    public function statusIconKey(): string
    {
        return match ($this) {
            self::NewReport => 'status-new',
            self::Resend => 'status-resend',
            self::Comment => 'status-comment',
        };
    }

    /**
     * @return array{background: string, color: string}
     */
    public function badgeColors(): array
    {
        return match ($this) {
            self::NewReport => ['background' => '#e9f3ed', 'color' => '#367052'],
            self::Resend => ['background' => '#e7eff5', 'color' => '#355c79'],
            self::Comment => ['background' => '#faf0dc', 'color' => '#87571b'],
        };
    }
}
