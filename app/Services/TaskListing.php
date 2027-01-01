<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Listados que leen las skills de Claude Code, por la API o por los comandos de artisan: así muestran lo mismo.
 */
class TaskListing
{
    /** @return Collection<int, Project> Proyectos con su número de tareas abiertas, los de más tareas primero. */
    public function projects(): Collection
    {
        return Project::query()
            ->accessible()
            ->with('organization')
            ->withCount(['tasks as abiertas_count' => fn (Builder $query) => $query->active()])
            ->orderByDesc('abiertas_count')
            ->orderBy('nombre')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  bool  $includeClosed  Por defecto solo las abiertas, las más urgentes primero.
     * @return Collection<int, Task>
     *
     * @throws NotFoundHttpException Si ningún proyecto tiene la carpeta.
     * @throws ValidationException Si el proyecto no existe o es ambiguo.
     */
    public function tasks(?string $folder = null, ?string $project = null, ?string $search = null, bool $includeClosed = false): Collection
    {
        $query = Task::query()->accessible()->with(['project', 'resolvedBy']);

        if (filled($folder)) {
            $folder = Project::normalizeFolder($folder);
            $projectIds = Project::query()->accessible()->where('carpeta', $folder)->pluck('id');

            // La skill reconoce este aviso y propone asociar un proyecto a la carpeta.
            if ($projectIds->isEmpty()) {
                throw new NotFoundHttpException("SIN_PROYECTO: ningún proyecto tiene la carpeta «{$folder}».");
            }

            $query->whereIn('project_id', $projectIds);
        }

        if (filled($project)) {
            $query->whereBelongsTo(Project::findByReferenceOrFail($project, Project::query()->accessible()));
        }

        if (filled($search)) {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $match) => $match
                ->whereLike('titulo', $pattern)
                ->orWhereLike('descripcion', $pattern));
        }

        $query->orderBy(Project::query()->withTrashed()->select('nombre')->whereColumn('projects.id', 'tasks.project_id'));

        $includeClosed
            ? $query->orderBy('project_id')->orderBy('numero')
            : $query->active()->orderByUrgency();

        return $query->get();
    }
}
