<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ResolveTaskRequest;
use App\Http\Resources\V1\TaskResource;
use App\Models\Task;

/** Marca una tarea como resuelta, con lo que se hizo y, si era un problema, su causa. */
class TaskResolutionController extends Controller
{
    public function update(ResolveTaskRequest $request, Task $tarea): TaskResource
    {
        $resolved = $tarea->resolve($request->validated('solucion'), $request->validated('causa'));

        // Otra persona del equipo pudo cerrarla antes: no se pisa lo que dejó escrito.
        abort_unless($resolved, 409, "La tarea {$tarea->codigo} ya está «{$tarea->estado->label()}».");

        return new TaskResource($tarea->load('project', 'organization'));
    }
}
