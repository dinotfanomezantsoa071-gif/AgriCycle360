<?php

namespace App\Enums;

enum CheckResult: string
{
    case Continue = 'continue';
    case ToVerify = 'to_verify';
    case Accepted = 'accepted';

    public function label(): string
    {
        return match ($this) {
            self::Continue => 'À poursuivre',
            self::ToVerify => 'À vérifier',
            self::Accepted => 'Accepté',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Continue => 'info',
            self::ToVerify => 'warn',
            self::Accepted => 'success',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Continue => 'lucide:refresh-cw',
            self::ToVerify => 'lucide:triangle-alert',
            self::Accepted => 'lucide:circle-check',
        };
    }
}
