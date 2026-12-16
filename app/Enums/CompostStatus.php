<?php

namespace App\Enums;

enum CompostStatus: string
{
    case Preparing = 'preparing';
    case Maturing = 'maturing';
    case ToCheck = 'to_check';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Depleted = 'depleted';

    public function label(): string
    {
        return match ($this) {
            self::Preparing => 'En préparation',
            self::Maturing => 'En maturation',
            self::ToCheck => 'À contrôler',
            self::Approved => 'Validé',
            self::Rejected => 'Refusé',
            self::Depleted => 'Épuisé',
        };
    }

    // success | info | warn | danger | muted (voir les classes tone-* du CSS)
    public function tone(): string
    {
        return match ($this) {
            self::Preparing, self::Depleted => 'muted',
            self::Maturing => 'info',
            self::ToCheck => 'warn',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Preparing => 'lucide:flask-conical',
            self::Maturing => 'lucide:hourglass',
            self::ToCheck => 'lucide:clipboard-check',
            self::Approved => 'lucide:badge-check',
            self::Rejected => 'lucide:circle-x',
            self::Depleted => 'lucide:package-x',
        };
    }
}
