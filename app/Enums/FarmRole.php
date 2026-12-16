<?php

namespace App\Enums;

enum FarmRole: string
{
    case Manager = 'manager';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Responsable',
            self::Agent => 'Agent / Technicien',
        };
    }
}
