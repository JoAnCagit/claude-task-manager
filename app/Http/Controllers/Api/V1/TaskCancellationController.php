<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CancelTaskRequest;
use App\Http\Resources\V1\TaskResource;
use App\Models\Task;

/** Marca una tarea como cancelada, con el motivo por el que no se va a hacer. */
class TaskCancellationController extends Controller
{
    public function update(CancelTaskRequest $request, Task $tarea): TaskResource
    {
        $canceled = $tarea->cancel($request->validated('motivo'));

        // Otra persona del equipo pudo cerrarla antes: no se pisa lo que dejó escrito.
        abort_unless($canceled, 409, "La tarea {$tarea->codigo} ya está «{$tarea->estado->label()}».");

        return new TaskResource($tarea->load('project', 'organization'));
    }
}
