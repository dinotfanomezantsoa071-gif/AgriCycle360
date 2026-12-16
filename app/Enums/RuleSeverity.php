<?php

namespace App\Enums;

enum RuleSeverity: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Faible',
            self::Medium => 'Moyenne',
            self::High => 'Élevée',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Low => 'info',
            self::Medium => 'warn',
            self::High => 'danger',
        };
    }
}
