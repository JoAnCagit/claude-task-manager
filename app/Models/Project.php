<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\HasSyncUuid;
use App\Models\Concerns\HasUtcTimestamps;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

    /** Sube el contador hasta `$number` si va por detrás, para no volver a entregar números que llegaron de otra instalación. */
    public static function raiseTaskCounter(int $projectId, int $number): void
    {
        DB::table('projects')->where('id', $projectId)->where('contador_tareas', '<', $number)->update(['contador_tareas' => $number]);
    }

    /**
     * Busca por código, id o nombre exacto y, si no hay ninguno, por coincidencia parcial única en el nombre.
     *
     * @param  Builder<Project>|null  $query  Proyectos entre los que se busca (por defecto, todos).
     *
     * @throws ValidationException Si no existe o la referencia es ambigua.
     */
    public static function findByReferenceOrFail(string $reference, ?Builder $query = null): self
    {
        $query ??= static::query();
        $reference = trim($reference);
        $fail = fn (string $message) => throw ValidationException::withMessages(['proyecto' => $message]);

        if ($reference === '') {
            $fail('Indica el proyecto.');
        }

        if ($project = $query->clone()->where('codigo', Str::upper($reference))->first()) {
            return $project;
        }

        if (ctype_digit($reference) && $project = $query->clone()->find((int) $reference)) {
            return $project;
        }

        $exact = $query->clone()->whereRaw('lower(nombre) = ?', [mb_strtolower($reference)])->get();
        $matches = $exact->isNotEmpty()
            ? $exact
            : $query->clone()->where('nombre', 'like', '%'.addcslashes($reference, '%_\\').'%')->get();

        return $matches->count() === 1
            ? $matches->first()
            : $fail($matches->isEmpty()
                ? "No existe el proyecto «{$reference}»."
                : "«{$reference}» coincide con varios proyectos: {$matches->pluck('nombre')->implode(', ')}. Usa el id.");
    }

    /** Proyectos a los que llega un usuario: los de organizaciones activas, como en el panel. */
    public function scopeAccessible(Builder $query): Builder
    {
        return $query->whereHas('organization', fn (Builder $organization) => $organization->where('activa', true));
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
