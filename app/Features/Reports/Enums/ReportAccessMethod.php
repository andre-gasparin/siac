<?php

namespace App\Features\Reports\Enums;

enum ReportAccessMethod: string
{
    case Token = 'token';
    case Authenticated = 'authenticated';

    public function label(): string
    {
        return match ($this) {
            self::Token => 'Link público',
            self::Authenticated => 'Autenticado',
        };
    }
}
