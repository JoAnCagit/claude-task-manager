<?php

namespace App\Filament\Pages;

use App\Casts\UtcDateTime;
use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Project;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Tablero con columnas por estado, ordenadas por prioridad y fecha; las tarjetas se arrastran entre columnas. */
class TaskBoard extends Page
{
    /** Máximo de tarjetas por columna; el resto se consulta en la lista de tareas. */
    public const CARDS_PER_COLUMN = 50;

    /** Las columnas «Resuelta» e «Implementada» solo muestran lo de los últimos días. */
    public const RESOLVED_DAYS = 14;

    protected static ?string $navigationLabel = 'Tablero';

    protected static ?string $title = 'Tablero de tareas';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'tablero';

    protected string $view = 'filament.pages.task-board';

    public ?int $projectId = null;

    public static function getNavigationGroup(): ?string
    {
        return 'Tareas';
    }

    /** @return list<TaskStatus> */
    public static function columns(): array
    {
        return [TaskStatus::Pendiente, TaskStatus::Esperando, TaskStatus::EnCurso, TaskStatus::Resuelta, TaskStatus::Implementada];
    }

    /** @return array<int|string, string> */
    public function projectOptions(): array
    {
        return Project::query()
            ->where('organization_id', Filament::getTenant()?->getKey())
            ->orderBy('nombre')
            ->pluck('nombre', 'id')
            ->all();
    }

    /** @return array<string, array{status: TaskStatus, total: int, tasks: Collection<int, Task>}> */
    public function board(): array
    {
        $board = [];

        foreach (self::columns() as $status) {
            $query = $this->baseQuery()->where('estado', $status->value);

            if ($status === TaskStatus::Resuelta) {
                $query->where('resuelta_en', '>=', UtcDateTime::toStorage(now()->subDays(self::RESOLVED_DAYS)))
                    ->orderByDesc('resuelta_en');
            } elseif ($status === TaskStatus::Implementada) {
                $query->where('implementada_en', '>=', UtcDateTime::toStorage(now()->subDays(self::RESOLVED_DAYS)))
                    ->orderByDesc('implementada_en');
            } else {
                // Primero por prioridad (alta, normal, baja) y después por fecha límite.
                $query->orderByRaw("case prioridad when 'alta' then 0 when 'normal' then 1 else 2 end")
                    ->orderByRaw('fecha_limite is null')->orderBy('fecha_limite')->orderBy('id');
            }

            $board[$status->value] = [
                'status' => $status,
                'total' => (clone $query)->count(),
                'tasks' => $query->limit(self::CARDS_PER_COLUMN)->get(),
            ];
        }

        return $board;
    }

    public function editUrl(Task $task): string
    {
        return TaskResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $task->getKey()]);
    }

    /** Mueve una tarea a otra columna (arrastrando la tarjeta o con el menú «Mover a…»). */
    public function moveTask(int $taskId, string $status): void
    {
        $target = TaskStatus::tryFrom($status);
        $task = $this->baseQuery(withFilters: false)->findOrFail($taskId);

        Gate::authorize('update', $task);

        if (! in_array($target, self::columns(), true) || $task->estado === $target) {
            return;
        }

        if ($target === TaskStatus::Esperando) {
            // Hay que decir a quién o a qué se espera antes de mover la tarea.
            $this->mountAction('waitingFor', ['task' => $task->getKey()]);

            return;
        }

        $task->update(['estado' => $target]);
    }

    public function waitingForAction(): Action
    {
        return Action::make('waitingFor')
            ->modalHeading('¿A quién o a qué estás esperando?')
            ->modalSubmitActionLabel('Mover a «Esperando»')
            ->modalWidth('md')
            ->schema([
                Textarea::make('esperando_a')
                    ->label('Esperando a / de qué depende')
                    ->helperText('Si es una lista, pon una cosa por línea.')
                    ->rows(2)
                    ->autosize()
                    ->required()
                    ->autofocus(),
            ])
            ->action(function (array $data, array $arguments): void {
                $task = $this->baseQuery(withFilters: false)->findOrFail($arguments['task']);

                Gate::authorize('update', $task);

                try {
                    $task->update([
                        'estado' => TaskStatus::Esperando,
                        'esperando_a' => $data['esperando_a'],
                    ]);
                } catch (ValidationException $e) {
                    Notification::make()->title('No se pudo mover la tarea')->body(collect($e->errors())->flatten()->first())->danger()->send();
                }
            });
    }

    private function baseQuery(bool $withFilters = true): Builder
    {
        return Task::query()
            ->where('organization_id', Filament::getTenant()?->getKey() ?? 0)
            ->with(['project', 'organization'])
            ->when($withFilters && $this->projectId, fn (Builder $query) => $query->where('project_id', $this->projectId));
    }
}
