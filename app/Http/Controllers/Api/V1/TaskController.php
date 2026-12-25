<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListTasksRequest;
use App\Http\Requests\Api\V1\StoreTaskRequest;
use App\Http\Resources\V1\TaskResource;
use App\Http\Resources\V1\TaskSummaryResource;
use App\Models\Task;
use App\Services\TaskListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaskController extends Controller
{
    public function index(ListTasksRequest $request, TaskListing $listing): AnonymousResourceCollection
    {
        return TaskSummaryResource::collection($listing->tasks(
            $request->validated('carpeta'),
            $request->validated('proyecto'),
            $request->validated('buscar'),
            $request->validated('estado') === ListTasksRequest::ALL,
        ));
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
