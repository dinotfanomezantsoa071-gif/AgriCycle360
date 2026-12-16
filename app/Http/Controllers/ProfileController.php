<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    // Désactivation (pas de suppression) : l'historique des lots, validations et finances reste intact
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        AuditLog::create([
            'farm_id' => null,
            'actor_user_id' => $user->id,
            'action' => 'user.deactivated',
            'entity_type' => 'user',
            'entity_id' => (string) $user->id,
            'old_values' => ['status' => 'active'],
            'new_values' => ['status' => 'inactive'],
            'ip_address' => $request->ip(),
            'occurred_at' => now(),
        ]);

        $user->tokens()->delete(); // révoque les jetons d'API
        $user->update(['status' => 'inactive']);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
