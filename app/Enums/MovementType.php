<?php

namespace App\Enums;

enum MovementType: string
{
    case Initial = 'initial';
    case Entry = 'entry';
    case Exit = 'exit';
    case Consumption = 'consumption';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Stock initial',
            self::Entry => 'Entrée',
            self::Exit => 'Sortie',
            self::Consumption => 'Utilisation',
            self::Adjustment => 'Ajustement',
        };
    }
}
