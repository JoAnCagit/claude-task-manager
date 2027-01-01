<?php

namespace App\Models;

use App\Models\Concerns\HasUtcTimestamps;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

/** Usuario global: no pertenece a ninguna organización, atiende todas las activas. Sin roles. */
#[Fillable(['name', 'email', 'password', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUtcTimestamps, Notifiable;

    /** Las notificaciones no tienen clave foránea hacia el usuario: se borran con él. En las tareas que resolvió queda su nombre. */
    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            $user->notifications()->delete();

            // Sin tocar `updated_at`: no es una modificación de la tarea.
            Task::withTrashed()
                ->where('resuelta_por', $user->getKey())
                ->toBase()
                ->update(['resuelta_por_nombre' => $user->getOriginal('name')]);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    /** Accesos con los que su Claude Code usa la API. */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Organization && $tenant->activa;
    }

    public function getTenants(Panel $panel): array|Collection
    {
        return Organization::query()->where('activa', true)->orderBy('nombre')->get();
    }
}
