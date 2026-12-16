<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRotationRuleRequest;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CropRotationRule;
use App\Models\Farm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RotationRuleController extends Controller
{
    public function index(Farm $farm)
    {
        $rules = CropRotationRule::forFarm($farm)
            ->orderByDesc('is_active')
            ->orderBy('previous_family')
            ->get();

        $families = Campaign::forFarm($farm)->whereNotNull('crop_family')->distinct()->pluck('crop_family')
            ->merge($rules->pluck('previous_family'))
            ->merge($rules->pluck('next_family'))
            ->unique(fn ($f) => mb_strtolower($f))
            ->sort()
            ->values();

        return view('rotation.index', compact('farm', 'rules', 'families'));
    }

    public function store(StoreRotationRuleRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();

        $rule = CropRotationRule::create([
            'farm_id' => $farm->id,
            'previous_family' => trim($data['previous_family']),
            'next_family' => trim($data['next_family']),
            'minimum_interval_days' => $data['minimum_interval_days'],
            'severity' => $data['severity'],
            'is_blocking' => $request->boolean('is_blocking'),
            'is_active' => true,
        ]);

        $this->audit($farm, $request, 'rotation_rule.created', $rule, null, $rule->only(
            ['previous_family', 'next_family', 'minimum_interval_days', 'severity', 'is_blocking']
        ));

        return redirect()->route('rotation.index', $farm)->with('success', 'Règle de rotation ajoutée.');
    }

    // On désactive plutôt que de supprimer : l'historique des règles reste lisible
    public function toggle(Request $request, Farm $farm, int $rule): RedirectResponse
    {
        Gate::authorize('manage', [CropRotationRule::class, $farm]);

        $rule = CropRotationRule::forFarm($farm)->findOrFail($rule);
        $was = $rule->is_active;
        $rule->update(['is_active' => ! $was]);

        $this->audit($farm, $request, 'rotation_rule.toggled', $rule, ['is_active' => $was], ['is_active' => $rule->is_active]);

        return redirect()->route('rotation.index', $farm)
            ->with('success', $rule->is_active ? 'Règle activée.' : 'Règle désactivée.');
    }

    private function audit(Farm $farm, Request $request, string $action, CropRotationRule $rule, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'farm_id' => $farm->id,
            'actor_user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'crop_rotation_rule',
            'entity_id' => (string) $rule->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'occurred_at' => now(),
        ]);
    }
}
