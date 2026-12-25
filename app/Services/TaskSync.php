<?php

namespace App\Services;

use App\Casts\LocalDate;
use App\Casts\UtcDateTime;
use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Exporta e importa proyectos y tareas de la organización activa en un archivo JSON, para compartirlas entre instalaciones.
 *
 * Los registros se reconocen por su `uuid`. Al importar: lo que no existe se crea y lo que ya existe se actualiza
 * solo si la versión del archivo es más reciente (`updated_at`). Las capturas (`imagenes`) no viajan en el archivo.
 */
class TaskSync
{
    public const FORMAT = 'gestor-tareas';

    /** 2: `fecha_limite` y `esperando_desde` son solo un día (en la 1, un instante en UTC). */
    public const VERSION = 2;

    /** Límite de los campos `string` de la base de datos (255) y de los de texto largo, para no aceptar contenido desmedido. */
    public const MAX_STRING = 255;

    public const MAX_TEXT = 20000;

    /**
     * Exporta proyectos de una organización, con sus tareas.
     *
     * @param  list<int>|null  $projectIds  Proyectos a exportar (todos los de la organización si es null).
     * @param  Carbon|null  $since  Solo tareas (y proyectos) modificados desde este instante.
     * @return array<string, mixed>
     */
    public function export(Organization $organization, ?array $projectIds = null, ?Carbon $since = null): array
    {
        $sinceStorage = $since ? UtcDateTime::toStorage($since) : null;

        $projects = Project::query()
            ->where('organization_id', $organization->id)
            ->when($projectIds !== null, fn ($query) => $query->whereKey($projectIds))
            ->orderBy('id')
            ->get();

        $payloadProjects = [];

        foreach ($projects as $project) {
            $tasks = Task::query()
                ->where('project_id', $project->id)
                ->when($sinceStorage, fn ($query) => $query->where('updated_at', '>=', $sinceStorage))
                ->orderBy('id')
                ->get();

            if ($sinceStorage && $tasks->isEmpty() && $project->updated_at?->lt($since)) {
                continue;
            }

            $this->assignMissingUuids([$project]);
            $this->assignMissingUuids($tasks);

            $payloadProjects[] = [
                'uuid' => $project->uuid,
                'codigo' => $project->codigo,
                'nombre' => $project->nombre,
                'carpeta' => $project->carpeta,
                'descripcion' => $project->descripcion,
                'estado' => $project->estado?->value,
                'created_at' => $this->toIso($project->created_at),
                'updated_at' => $this->toIso($project->updated_at),
                'tareas' => $tasks->map(fn (Task $task): array => [
                    'uuid' => $task->uuid,
                    'codigo' => $task->codigo,
                    'titulo' => $task->titulo,
                    'tipo' => $task->tipo?->value,
                    'fecha_inicio' => $task->fecha_inicio?->format('Y-m-d'),
                    'prioridad' => $task->prioridad?->value,
                    'estado' => $task->estado?->value,
                    'fecha_limite' => $task->fecha_limite?->format('Y-m-d'),
                    'esperando_a' => $task->esperando_a,
                    'esperando_desde' => $task->esperando_desde?->format('Y-m-d'),
                    'resuelta_en' => $this->toIso($task->resuelta_en),
                    'implementada_en' => $this->toIso($task->implementada_en),
                    'descripcion' => $task->descripcion,
                    'causa' => $task->causa,
                    'solucion' => $task->solucion,
                    'created_at' => $this->toIso($task->created_at),
                    'updated_at' => $this->toIso($task->updated_at),
                ])->values()->all(),
            ];
        }

        return [
            'formato' => self::FORMAT,
            'version' => self::VERSION,
            'exportado_en' => $this->toIso(now()),
            'desde' => $this->toIso($since),
            'organizacion' => $organization->nombre,
            'proyectos' => $payloadProjects,
        ];
    }

    /** @param  list<int>|null  $projectIds */
    public function exportJson(Organization $organization, ?array $projectIds = null, ?Carbon $since = null): string
    {
        return json_encode(
            $this->export($organization, $projectIds, $since),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Importa un archivo exportado a la organización indicada.
     *
     * @return array{projects_created: int, projects_updated: int, tasks_created: int, tasks_updated: int, tasks_unchanged: int, elsewhere: list<array{project: string, organization: string}>, skipped: list<string>}
     *
     * @throws InvalidArgumentException si el archivo no es un export válido.
     */
    public function importJson(Organization $organization, string $json): array
    {
        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('El archivo no es un JSON válido.');
        }

        return $this->import($organization, is_array($payload) ? $payload : []);
    }

    /**
     * Todo o nada: si falla algo grave, no se guarda nada.
     *
     * @param  array<string, mixed>  $payload
     * @return array{projects_created: int, projects_updated: int, tasks_created: int, tasks_updated: int, tasks_unchanged: int, elsewhere: list<array{project: string, organization: string}>, skipped: list<string>}
     */
    public function import(Organization $organization, array $payload): array
    {
        if (($payload['formato'] ?? null) !== self::FORMAT || ! is_array($payload['proyectos'] ?? null)) {
            throw new InvalidArgumentException('El archivo no es una exportación del Gestor de tareas.');
        }

        if ((int) ($payload['version'] ?? 0) > self::VERSION) {
            throw new InvalidArgumentException('El archivo es de una versión más nueva de la aplicación. Actualiza esta instalación e inténtalo de nuevo.');
        }

        $result = [
            'projects_created' => 0,
            'projects_updated' => 0,
            'tasks_created' => 0,
            'tasks_updated' => 0,
            'tasks_unchanged' => 0,
            'elsewhere' => [],
            'skipped' => [],
        ];

        DB::transaction(function () use ($organization, $payload, &$result): void {
            foreach ($payload['proyectos'] as $data) {
                if (! is_array($data)) {
                    continue;
                }

                $project = $this->syncProject($organization, $data, $result);

                if (! $project) {
                    continue;
                }

                foreach ((array) ($data['tareas'] ?? []) as $taskData) {
                    if (is_array($taskData)) {
                        $this->syncTask($organization, $project, $taskData, $result);
                    }
                }
            }
        });

        return $result;
    }

    /**
     * Busca el proyecto en la organización activa, por uuid y si no por nombre (adoptando entonces el uuid del archivo).
     * Si solo existe en otra organización no lo importa: lo anota en `elsewhere` para avisar al usuario.
     * Si no existe en ninguna, lo crea en la organización activa.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $result
     */
    protected function syncProject(Organization $organization, array $data, array &$result): ?Project
    {
        $status = ProjectStatus::tryFrom($this->stringOrEmpty($data['estado'] ?? null));

        if (
            ! $this->isUuid($data['uuid'] ?? null)
            || ! $status
            || ! $this->isText($data['nombre'] ?? null, self::MAX_STRING, required: true)
            || ! $this->isText($data['descripcion'] ?? null, self::MAX_TEXT)
            || ! $this->isText($data['carpeta'] ?? null, self::MAX_STRING)
        ) {
            $result['skipped'][] = 'Un proyecto del archivo tiene datos no válidos: '.$this->labelOf($data['nombre'] ?? null, 'sin nombre').'.';

            return null;
        }

        $byUuid = Project::withTrashed()->where('uuid', $data['uuid'])->first();

        if ($byUuid && $byUuid->organization_id !== $organization->id) {
            $this->reportElsewhere($byUuid, $result);

            return null;
        }

        $project = $byUuid ?? Project::withTrashed()
            ->where('organization_id', $organization->id)
            ->whereRaw('LOWER(nombre) = ?', [Str::lower($data['nombre'])])
            ->orderBy('id')
            ->first();

        if (! $project) {
            $other = Project::query()
                ->where('organization_id', '!=', $organization->id)
                ->whereRaw('LOWER(nombre) = ?', [Str::lower($data['nombre'])])
                ->whereHas('organization', fn ($query) => $query->where('activa', true))
                ->orderBy('id')
                ->first();

            if ($other) {
                $this->reportElsewhere($other, $result);

                return null;
            }
        }

        if ($project?->trashed()) {
            $result['skipped'][] = "El proyecto «{$project->nombre}» está eliminado aquí; se han omitido sus tareas.";

            return null;
        }

        $attributes = [
            'nombre' => $data['nombre'],
            'descripcion' => $data['descripcion'] ?? null,
            'estado' => $status,
        ];

        if (! $project) {
            $project = new Project([...$attributes, 'organization_id' => $organization->id, 'carpeta' => Project::normalizeFolder($data['carpeta'] ?? null)]);
            $project->uuid = $data['uuid'];
            $project->codigo = $this->availableProjectCode($data['codigo'] ?? null, $data['nombre']);
            $this->saveWithDates($project, $data);
            $result['projects_created']++;

            return $project;
        }

        if ($project->uuid !== $data['uuid']) {
            $this->storeUuid($project, $data['uuid']);
        }

        if ($this->isNewer($data, $project)) {
            $project->fill($attributes);
            $this->saveWithDates($project, $data);
            $result['projects_updated']++;
        }

        return $project;
    }

    /** Adopta el código del archivo si está libre; si no, propone otro (se puede cambiar después). */
    protected function availableProjectCode(mixed $code, string $nombre): string
    {
        $code = is_string($code) ? Str::upper(trim($code)) : '';

        return preg_match(Project::CODE_PATTERN, $code) && ! Project::withTrashed()->where('codigo', $code)->exists()
            ? $code
            : Project::suggestCode($nombre, Project::withTrashed()->pluck('codigo')->all());
    }

    /** @param  array<string, mixed>  $result */
    protected function reportElsewhere(Project $project, array &$result): void
    {
        $result['elsewhere'][] = [
            'project' => $project->nombre,
            'organization' => $project->organization()->withTrashed()->value('nombre'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $result
     */
    protected function syncTask(Organization $organization, Project $project, array $data, array &$result): void
    {
        $label = '«'.$this->labelOf($data['titulo'] ?? null, 'sin título').'»';
        $attributes = $this->taskAttributes($data);

        if (! $this->isUuid($data['uuid'] ?? null) || ! $attributes) {
            $result['skipped'][] = "La tarea {$label} se ha omitido: datos no válidos.";

            return;
        }

        $task = Task::withTrashed()->where('uuid', $data['uuid'])->first();

        if ($task && $task->organization_id !== $organization->id) {
            $result['skipped'][] = "La tarea {$label} ya existe aquí en otra organización.";

            return;
        }

        if ($task?->trashed()) {
            $result['skipped'][] = "La tarea {$label} está eliminada aquí; no se ha restaurado.";

            return;
        }

        if (! $task) {
            $task = new Task([...$attributes, 'organization_id' => $organization->id, 'project_id' => $project->id]);
            $task->uuid = $data['uuid'];
            // El número es local: otra instalación pudo dar el mismo a otra tarea del proyecto.
            $task->assignNumberIfMissing();
            $this->saveWithDates($task, $data);
            $result['tasks_created']++;

            return;
        }

        if (! $this->isNewer($data, $task)) {
            $result['tasks_unchanged']++;

            return;
        }

        $task->fill([...$attributes, 'project_id' => $project->id]);

        // Un plazo nuevo vuelve a permitir el aviso de «vencida».
        if ($task->isDirty('fecha_limite')) {
            $task->vencida_avisada_en = null;
        }

        $this->saveWithDates($task, $data);
        $result['tasks_updated']++;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null null si faltan datos obligatorios o un valor no es válido.
     */
    protected function taskAttributes(array $data): ?array
    {
        $status = TaskStatus::tryFrom($this->stringOrEmpty($data['estado'] ?? null));
        $priority = TaskPriority::tryFrom($this->stringOrEmpty($data['prioridad'] ?? null));
        $type = filled($data['tipo'] ?? null) ? TaskType::tryFrom($this->stringOrEmpty($data['tipo'])) : null;

        if (! $status || ! $priority || (filled($data['tipo'] ?? null) && ! $type)) {
            return null;
        }

        if (
            ! $this->isText($data['titulo'] ?? null, self::MAX_STRING, required: true)
            || ! $this->isText($data['esperando_a'] ?? null, self::MAX_TEXT)
            || ! $this->isText($data['descripcion'] ?? null, self::MAX_TEXT)
            || ! $this->isText($data['causa'] ?? null, self::MAX_TEXT)
            || ! $this->isText($data['solucion'] ?? null, self::MAX_TEXT)
        ) {
            return null;
        }

        if ($status === TaskStatus::Esperando && blank($data['esperando_a'] ?? null)) {
            return null;
        }

        return [
            'titulo' => $data['titulo'],
            'tipo' => $type,
            'fecha_inicio' => $this->parseDay($data['fecha_inicio'] ?? null) ?? now()->format('Y-m-d'),
            'prioridad' => $priority,
            'estado' => $status,
            'fecha_limite' => $this->parseDay($data['fecha_limite'] ?? null),
            'esperando_a' => $data['esperando_a'] ?? null,
            'esperando_desde' => $this->parseDay($data['esperando_desde'] ?? null),
            'resuelta_en' => $this->parseDate($data['resuelta_en'] ?? null),
            'implementada_en' => $this->parseDate($data['implementada_en'] ?? null),
            'descripcion' => $data['descripcion'] ?? null,
            'causa' => $data['causa'] ?? null,
            'solucion' => $data['solucion'] ?? null,
        ];
    }

    /**
     * Guarda respetando las fechas del archivo y sin pasar por los observadores:
     * los campos automáticos (`resuelta_en`, etc.) ya vienen calculados de la instalación de origen.
     *
     * @param  array<string, mixed>  $data
     */
    protected function saveWithDates(Model $model, array $data): void
    {
        $model->timestamps = false;
        $model->created_at ??= $this->parseTimestamp($data['created_at'] ?? null) ?? now();
        $model->updated_at = $this->parseTimestamp($data['updated_at'] ?? null) ?? now();
        $model->saveQuietly();
    }

    /** @param  array<string, mixed>  $data */
    protected function isNewer(array $data, Model $local): bool
    {
        $incoming = $this->parseTimestamp($data['updated_at'] ?? null);

        return $incoming !== null && ($local->updated_at === null || $incoming->greaterThan($local->updated_at));
    }

    /** Los registros creados con los eventos desactivados (p. ej. por el seeder) no tienen uuid todavía. */
    protected function assignMissingUuids(iterable $models): void
    {
        foreach ($models as $model) {
            if (blank($model->uuid)) {
                $this->storeUuid($model, (string) Str::uuid7());
            }
        }
    }

    /** Guarda el uuid sin tocar `updated_at`: la fecha de modificación decide qué versión es más reciente. */
    protected function storeUuid(Model $model, string $uuid): void
    {
        $model->timestamps = false;
        $model->forceFill(['uuid' => $uuid])->saveQuietly();
        $model->timestamps = true;
    }

    protected function toIso(?Carbon $date): ?string
    {
        return $date?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** Día del archivo. Si es solo una fecha no se convierte; los instantes de la versión 1, al día que eran aquí. */
    protected function parseDay(mixed $value): ?string
    {
        if (is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
        }

        $date = $this->parseDate($value);

        return $date ? LocalDate::toStorage($date) : null;
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if (blank($value) || ! is_string($value)) {
            return null;
        }

        try {
            return Carbon::parse($value, 'UTC')->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Fecha de creación o modificación del archivo. Nunca en el futuro: una fecha futura (por error o a propósito)
     * ganaría siempre la comparación de `isNewer()` y haría que se ignoraran los cambios posteriores del resto del equipo.
     */
    protected function parseTimestamp(mixed $value): ?Carbon
    {
        $date = $this->parseDate($value);

        return $date?->greaterThan(now()) ? now() : $date;
    }

    /** Texto (o null) que cabe en el campo: evita errores de tipo con valores que no son cadenas y contenido desmedido. */
    protected function isText(mixed $value, int $max, bool $required = false): bool
    {
        if ($value === null) {
            return ! $required;
        }

        return is_string($value) && ! ($required && trim($value) === '') && mb_strlen($value) <= $max;
    }

    protected function stringOrEmpty(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** Nombre o título para los avisos, cortado y sin fallar si el archivo trae algo que no es texto. */
    protected function labelOf(mixed $value, string $fallback): string
    {
        return is_string($value) && trim($value) !== '' ? Str::limit($value, 60) : $fallback;
    }

    protected function isUuid(mixed $value): bool
    {
        return is_string($value) && Str::isUuid($value);
    }
}
