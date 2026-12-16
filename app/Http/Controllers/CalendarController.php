<?php

namespace App\Http\Controllers;

use App\Models\Farm;
use App\Services\CalendarService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarController extends Controller
{
    // Lecture seule : tout membre actif de l'exploitation (le middleware farm.member a déjà filtré)
    public function events(Request $request, Farm $farm, CalendarService $calendar): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/'],
        ], [
            'month.required' => 'Le mois est obligatoire.',
            'month.regex' => 'Le mois doit être au format AAAA-MM.',
        ]);

        $first = Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay();

        // La grille affiche 6 semaines complètes, du lundi au dimanche
        $from = $first->copy()->startOfWeek(Carbon::MONDAY);
        $to = $first->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        return response()->json([
            'month' => $data['month'],
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'events' => $calendar->events($farm, $from, $to),
        ]);
    }
}
