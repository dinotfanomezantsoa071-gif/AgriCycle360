<?php

namespace App\Enums;

enum StockCategory: string
{
    case Seed = 'seed';
    case Fertilizer = 'fertilizer';
    case AnimalFeed = 'animal_feed';
    case OrganicWaste = 'organic_waste';
    case Compost = 'compost';

    public function label(): string
    {
        return match ($this) {
            self::Seed => 'Semences',
            self::Fertilizer => 'Engrais',
            self::AnimalFeed => 'Aliments animaux',
            self::OrganicWaste => 'Déchets organiques',
            self::Compost => 'Compost',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Seed => 'lucide:sprout',
            self::Fertilizer => 'lucide:flask-conical',
            self::AnimalFeed => 'lucide:egg',
            self::OrganicWaste => 'lucide:leaf',
            self::Compost => 'lucide:recycle',
        };
    }

    // Les articles de compost naissent avec leur lot : on ne les crée pas à la main
    public static function manual(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c !== self::Compost));
    }
}
