<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\HasUtcTimestamps;
use Database\Factories\ApiTokenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Acceso personal a la API, para el Claude Code de un miembro del equipo. El token solo se conoce al crearlo. */
class ApiToken extends Model
{
    /** @use HasFactory<ApiTokenFactory> */
    use HasFactory, HasUtcTimestamps;

    public const PREFIX = 'gdt_';

    protected $fillable = ['nombre'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['ultimo_uso_en' => UtcDateTime::class];
    }

    /** Crea un acceso y devuelve el token en claro, que no se puede volver a consultar. */
    public static function issue(User $user, string $nombre): string
    {
        $plain = self::PREFIX.Str::random(48);

        $token = new self(['nombre' => $nombre]);
        $token->user_id = $user->getKey();
        $token->token_hash = self::hash($plain);
        $token->save();

        return $plain;
    }

    /** Usuario al que pertenece el token, o null si no existe o se revocó. */
    public static function authenticate(?string $plain): ?User
    {
        if (blank($plain)) {
            return null;
        }

        $token = static::query()->with('user')->where('token_hash', self::hash($plain))->first();

        // Como mucho una escritura por minuto: basta para saber si un acceso se sigue usando.
        if ($token && ! $token->ultimo_uso_en?->isAfter(now()->subMinute())) {
            $token->ultimo_uso_en = now();
            $token->save();
        }

        return $token?->user;
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
