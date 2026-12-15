<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListTasksRequest;
use App\Http\Requests\Api\V1\StoreTaskRequest;
use App\Http\Resources\V1\TaskResource;
use App\Http\Resources\V1\TaskSummaryResource;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaskController extends Controller
{
    public function index(ListTasksRequest $request): AnonymousResourceCollection
    {
        $query = Task::query()->accessible()->with('project');

        if ($request->filled('carpeta')) {
            $folder = Project::normalizeFolder($request->string('carpeta')->toString());
            $projectIds = Project::query()->accessible()->where('carpeta', $folder)->pluck('id');

            // La skill reconoce este 404 y propone asociar un proyecto a la carpeta.
            abort_if($projectIds->isEmpty(), 404, "SIN_PROYECTO: ningún proyecto tiene la carpeta «{$folder}».");

            $query->whereIn('project_id', $projectIds);
        }

        if ($request->filled('proyecto')) {
            $project = Project::findByReferenceOrFail($request->string('proyecto')->toString(), Project::query()->accessible());
            $query->whereBelongsTo($project);
        }

        if ($request->filled('buscar')) {
            $pattern = '%'.addcslashes($request->string('buscar')->toString(), '%_\\').'%';
            $query->where(fn (Builder $match) => $match
                ->whereLike('titulo', $pattern)
                ->orWhereLike('descripcion', $pattern));
        }

        $query->orderBy(Project::query()->withTrashed()->select('nombre')->whereColumn('projects.id', 'tasks.project_id'));

        $request->string('estado')->toString() === ListTasksRequest::ALL
            ? $query->orderBy('project_id')->orderBy('numero')
            : $query->active()->orderByUrgency();

        return TaskSummaryResource::collection($query->get());
    }

    public function show(Task $tarea): TaskResource
    {
        return new TaskResource($tarea->load('project', 'organization'));
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = new Task($request->taskAttributes());

        if ($request->boolean('simular')) {
            return response()->json([
                'message' => "[simulación] Se crearía «{$task->titulo}» en {$task->project->nombre} ({$task->tipo->label()}, prioridad {$task->prioridad->label()}, {$task->estado->label()}).",
            ]);
        }

        // `fecha_inicio`, el número y los campos de «esperando» los ajusta TaskObserver.
        $task->save();

        return (new TaskResource($task->load('project', 'organization')))->response()->setStatusCode(201);
    }
}
