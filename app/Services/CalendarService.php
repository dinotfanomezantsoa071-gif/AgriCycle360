<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\CompostStatus;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use Carbon\CarbonInterface;

// Événements du calendrier d'UNE exploitation sur une période (RM01 : forFarm partout)
class CalendarService
{
    public function events(Farm $farm, CarbonInterface $from, CarbonInterface $to): array
    {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        // Campagnes qui chevauchent la période (les annulées sont exclues du planning)
        $campaigns = Campaign::forFarm($farm)
            ->with('productionUnit')
            ->where('status', '!=', CampaignStatus::Cancelled->value)
            ->whereDate('start_date', '<=', $toDate)
            ->where(function ($q) use ($fromDate) {
                $q->whereDate('end_date', '>=', $fromDate)
                    ->orWhere(fn ($w) => $w->whereNull('end_date')->whereDate('expected_end_date', '>=', $fromDate));
            })
            ->orderBy('start_date')
            ->limit(200)
            ->get()
            ->map(fn (Campaign $c) => [
                'type' => 'campaign',
                'id' => $c->id,
                'title' => $c->name,
                'subtitle' => $c->productionUnit->code.' · '.$c->production_name,
                'start' => $c->start_date->toDateString(),
                'end' => ($c->end_date ?? $c->expected_end_date)->toDateString(),
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'tone' => $c->status->tone(),
                'icon' => $c->status->icon(),
                'url' => route('campaigns.show', [$farm, $c->id]),
            ])
            ->all();

        // Dates de maturation prévues des lots encore utiles (ni refusés, ni épuisés)
        $maturities = CompostBatch::forFarm($farm)
            ->whereNotIn('status', [CompostStatus::Rejected->value, CompostStatus::Depleted->value])
            ->whereBetween('expected_maturity_date', [$fromDate, $toDate])
            ->orderBy('expected_maturity_date')
            ->limit(200)
            ->get()
            ->map(fn (CompostBatch $b) => [
                'type' => 'maturity',
                'id' => $b->id,
                'title' => $b->code,
                'subtitle' => 'Maturation prévue',
                'date' => $b->expected_maturity_date->toDateString(),
                'status' => $b->status->value,
                'status_label' => $b->status->label(),
                'tone' => $b->status->tone(),
                'icon' => 'lucide:recycle',
                'url' => route('compost.show', [$farm, $b->id]),
            ])
            ->all();

        return array_merge($campaigns, $maturities);
    }
}
