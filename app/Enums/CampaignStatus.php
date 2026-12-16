<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planifiée',
            self::InProgress => 'En cours',
            self::Completed => 'Terminée',
            self::Cancelled => 'Annulée',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Planned => 'info',
            self::InProgress => 'success',
            self::Completed => 'muted',
            self::Cancelled => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Planned => 'lucide:calendar-clock',
            self::InProgress => 'lucide:sprout',
            self::Completed => 'lucide:circle-check',
            self::Cancelled => 'lucide:circle-x',
        };
    }
}
