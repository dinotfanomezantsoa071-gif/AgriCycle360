<?php

namespace App\Models;

use App\Enums\FarmRole;
use App\Enums\PlatformRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'platform_role', 'status'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'platform_role' => PlatformRole::class,
        ];
    }

    public function farms(): BelongsToMany
    {
        return $this->belongsToMany(Farm::class)->withPivot(['role', 'status', 'joined_at']);
    }

    public function isPlatformAdmin(): bool
    {
        return $this->platform_role === PlatformRole::PlatformAdmin;
    }

    // Rôle de l'utilisateur dans UNE exploitation (null s'il n'en est pas membre actif)
    public function roleInFarm(Farm|int $farm): ?FarmRole
    {
        $farmId = $farm instanceof Farm ? $farm->id : $farm;
        $role = $this->farms()->where('farms.id', $farmId)->wherePivot('status', 'active')->first()?->pivot->role;

        return $role ? FarmRole::from($role) : null;
    }
}
