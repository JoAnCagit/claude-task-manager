<?php

namespace App\Models;

use App\Casts\LocalDate;
use App\Casts\UtcDateTime;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Concerns\HasSyncUuid;
use App\Models\Concerns\HasUtcTimestamps;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, HasSyncUuid, HasUtcTimestamps, SoftDeletes;

    protected $attributes = [
        'tipo' => 'funcionalidad',
        'prioridad' => 'normal',
        'estado' => 'pendiente',
    ];

    protected $fillable = [
        'organization_id', 'project_id', 'numero', 'titulo', 'tipo', 'fecha_inicio', 'prioridad', 'estado', 'fecha_limite',
        'esperando_a', 'esperando_desde', 'resuelta_en', 'resuelta_por', 'resuelta_por_nombre', 'implementada_en', 'vencida_avisada_en', 'descripcion', 'causa', 'solucion', 'imagenes',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TaskType::class,
            'estado' => TaskStatus::class,
            'prioridad' => TaskPriority::class,
            'fecha_inicio' => 'date',
            'fecha_limite' => LocalDate::class,
            'esperando_desde' => LocalDate::class,
            'resuelta_en' => UtcDateTime::class,
            'implementada_en' => UtcDateTime::class,
            'vencida_avisada_en' => UtcDateTime::class,
            'imagenes' => 'array',
        ];
    }

    /** Código legible de la tarea, con el prefijo de su proyecto y su número consecutivo (p. ej. GES-12). */
    protected function codigo(): Attribute
    {
        return Attribute::get(fn (): string => $this->numero && $this->project?->codigo
            ? "{$this->project->codigo}-{$this->numero}"
            : "#{$this->getKey()}");
    }

    public function assignNumberIfMissing(): void
    {
        if (! $this->numero && $this->project_id) {
            $this->numero = Project::reserveTaskNumber($this->project_id);
        }
    }

    /**
     * Busca por código (GES-12, sin distinguir mayúsculas) o, si es solo un número, por id.
     *
     * @param  Builder<Task>|null  $query  Tareas entre las que se busca (por defecto, todas).
     */
    public static function findByReference(string $reference, ?Builder $query = null): ?self
    {
        $query ??= static::query();
        $reference = trim($reference);

        if (preg_match('/^([A-Za-z][A-Za-z0-9]*)-(\d+)$/', $reference, $matches)) {
            return $query
                ->where('numero', (int) $matches[2])
                ->whereHas('project', fn (Builder $query) => $query->where('codigo', Str::upper($matches[1])))
                ->first();
        }

        return ctype_digit($reference) ? $query->find((int) $reference) : null;
    }

    /**
     * Marca la tarea como resuelta y guarda la causa y la solución; la descripción no se toca.
     *
     * @param  User|null  $user  Quién la resuelve (por defecto, quien tiene la sesión iniciada).
     * @return bool False si ya estaba cerrada (no se cambia nada).
     */
    public function resolve(string $solucion, ?string $causa = null, ?User $user = null): bool
    {
        return $this->close(TaskStatus::Resuelta, $solucion, $causa, $user);
    }

    /**
     * Marca la tarea como cancelada; el motivo se guarda en `solucion`.
     *
     * @return bool False si ya estaba cerrada (no se cambia nada).
     */
    public function cancel(string $motivo): bool
    {
        return $this->close(TaskStatus::Cancelada, $motivo);
    }

    /** Bloquea la fila para que, si dos personas la cierran a la vez, solo cuente la primera. */
    private function close(TaskStatus $estado, string $solucion, ?string $causa = null, ?User $user = null): bool
    {
        return DB::transaction(function () use ($estado, $solucion, $causa, $user): bool {
            static::query()->whereKey($this->getKey())->lockForUpdate()->first();
            $this->refresh();

            if ($this->estado?->isClosed()) {
                return false;
            }

            $this->causa = blank($causa) ? null : trim($causa);
            $this->solucion = trim($solucion);
            $this->resuelta_por = $user?->getKey();
            // `resuelta_en`, `resuelta_por` (si no se indica) y los campos de «esperando» los ajusta TaskObserver.
            $this->estado = $estado;

            return $this->save();
        });
    }

    /** Tareas a las que llega un usuario: las de proyectos sin borrar de organizaciones activas, como en el panel. */
    public function scopeAccessible(Builder $query): Builder
    {
        return $query->whereHas('project', fn (Builder $project) => $project->whereNull('projects.deleted_at')->accessible());
    }

    /** Vencidas, prioridad alta, fecha límite más próxima y más antiguas primero. */
    public function scopeOrderByUrgency(Builder $query): Builder
    {
        return $query
            ->orderByRaw('CASE WHEN fecha_limite < ? THEN 0 ELSE 1 END', [LocalDate::toStorage(now())])
            ->orderByRaw('CASE prioridad WHEN ? THEN 0 WHEN ? THEN 1 ELSE 2 END', [TaskPriority::Alta->value, TaskPriority::Normal->value])
            ->orderByRaw('CASE WHEN fecha_limite IS NULL THEN 1 ELSE 0 END')
            ->orderBy('fecha_limite')
            ->orderBy('fecha_inicio')
            ->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('estado', TaskStatus::closedValues());
    }

    /** Vence al terminar su día: la que vence hoy todavía no está vencida. */
    public function scopeOverdue(Builder $query, ?Carbon $at = null): Builder
    {
        return $query
            ->active()
            ->whereNotNull('fecha_limite')
            ->where('fecha_limite', '<', LocalDate::toStorage($at ?? now()));
    }

    /** Desde el día de `$start` hasta el anterior al de `$end`. */
    public function scopeDueBetween(Builder $query, Carbon $start, Carbon $end): Builder
    {
        return $query
            ->active()
            ->whereNotNull('fecha_limite')
            ->where('fecha_limite', '>=', LocalDate::toStorage($start))
            ->where('fecha_limite', '<', LocalDate::toStorage($end));
    }

    /** Tareas que llevan esperando a algo o alguien N días o más (por defecto, `tasks.waiting_alert_after_days`). */
    public function scopeWaitingTooLong(Builder $query, ?Carbon $at = null): Builder
    {
        $days = max(1, (int) config('tasks.waiting_alert_after_days', 3));

        return $query
            ->where('estado', TaskStatus::Esperando->value)
            ->where('esperando_desde', '<=', LocalDate::toStorage(($at ?? now())->copy()->subDays($days)));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** Usuario que la resolvió; null si no está resuelta, no se sabe o no es usuario de aquí (ver `resolverName()`). */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelta_por');
    }

    /** Nombre de quien la resolvió, aunque no sea usuario de esta instalación. */
    public function resolverName(): ?string
    {
        return $this->resolvedBy?->name ?? $this->resuelta_por_nombre;
    }

    public function isOverdue(?Carbon $now = null): bool
    {
        return $this->fecha_limite !== null
            && LocalDate::toStorage($this->fecha_limite) < LocalDate::toStorage($now ?? now())
            && ! $this->estado?->isClosed();
    }

    /** Días desde que se indicó hacerla hasta hoy (o hasta que se resolvió). */
    public function ageDays(): int
    {
        if (! $this->fecha_inicio) {
            return 0;
        }

        $end = $this->estado?->isClosed() && $this->resuelta_en ? $this->resuelta_en : now();

        return max(0, (int) $this->fecha_inicio->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()));
    }

    /**
     * «Esperando a» en una sola línea, para mostrarlo dentro de un texto: si es una
     * lista (una cosa por línea, con o sin viñetas), las une con comas.
     */
    public function waitingForSummary(): ?string
    {
        if (blank($this->esperando_a)) {
            return null;
        }

        return collect(preg_split('/\R/u', $this->esperando_a))
            ->map(fn (string $line): string => trim(preg_replace('/^\s*[-*•]\s*/u', '', $line)))
            ->filter()
            ->implode(', ');
    }

    /** Días completos que lleva esperando (0 si no está en «Esperando»). */
    public function waitingDays(): int
    {
        if ($this->estado !== TaskStatus::Esperando || ! $this->esperando_desde) {
            return 0;
        }

        return (int) $this->esperando_desde->copy()->startOfDay()->diffInDays(now()->startOfDay());
    }
}
