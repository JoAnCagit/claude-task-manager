<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\HasSyncUuid;
use App\Models\Concerns\HasUtcTimestamps;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasSyncUuid, HasUtcTimestamps, SoftDeletes;

    protected $fillable = ['organization_id', 'codigo', 'nombre', 'carpeta', 'descripcion', 'estado'];

    /** Deja solo el nombre de la carpeta, aunque se pegue la ruta completa. */
    public static function normalizeFolder(?string $value): ?string
    {
        $folder = basename(str_replace('\\', '/', rtrim(trim((string) $value), '/\\')));

        return $folder === '' ? null : $folder;
    }

    public const CODE_PATTERN = '/^[A-Z][A-Z0-9]{1,5}$/';

    /**
     * Propone un código corto (p. ej. «GES» para «Gestor de tareas») que no esté en `$taken`.
     *
     * @param  list<string>  $taken  Códigos ya en uso.
     */
    public static function suggestCode(string $nombre, array $taken = []): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', Str::upper(Str::ascii($nombre)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $base = substr(preg_replace('/^[0-9]+/', '', $words[0] ?? '') ?? '', 0, 3);

        if (strlen($base) < 2) {
            $base = 'PRY';
        }

        $code = $base;

        for ($suffix = 2; in_array($code, $taken, true); $suffix++) {
            $code = $base.$suffix;
        }

        return $code;
    }

    /** El código se guarda siempre en mayúsculas y sin espacios, venga de donde venga. */
    protected function codigo(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null ? null : Str::upper(trim($value)));
    }

    public function assignCodeIfMissing(): void
    {
        if (blank($this->codigo)) {
            $this->codigo = static::suggestCode($this->nombre, static::withTrashed()->pluck('codigo')->filter()->all());
        }
    }

    /** Reserva el siguiente número de tarea del proyecto. El contador no baja nunca: los números no se reutilizan. */
    public static function reserveTaskNumber(int $projectId): int
    {
        return DB::transaction(function () use ($projectId): int {
            // Con el query builder, para no tocar `updated_at` del proyecto: de él depende la sincronización.
            DB::table('projects')->where('id', $projectId)->increment('contador_tareas');

            return (int) DB::table('projects')->where('id', $projectId)->value('contador_tareas');
        });
    }

    protected function casts(): array
    {
        return ['estado' => ProjectStatus::class];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
