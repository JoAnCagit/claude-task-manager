<?php

namespace App\Observers;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Validation\ValidationException;

class TaskObserver
{
    /** Cada tarea recibe el siguiente número consecutivo de su proyecto (GES-1, GES-2…). */
    public function creating(Task $task): void
    {
        $task->assignNumberIfMissing();
    }

    public function saving(Task $task): void
    {
        // Si no se indica, la tarea empieza hoy (hora local).
        if (! $task->fecha_inicio) {
            $task->fecha_inicio = now()->startOfDay();
        }

        // Que el proyecto sea de la misma organización lo garantiza la FK compuesta de `tasks`.
        if ($task->exists && $task->isDirty('fecha_limite')) {
            $task->vencida_avisada_en = null;
        }

        $was = $task->exists ? TaskStatus::tryFrom((string) $task->getRawOriginal('estado')) : null;

        if ($task->estado === TaskStatus::Esperando) {
            if (blank($task->esperando_a)) {
                throw ValidationException::withMessages([
                    'esperando_a' => 'Indica a quién o a qué estás esperando.',
                ]);
            }

            if (! $task->esperando_desde || ($task->exists && $was !== TaskStatus::Esperando)) {
                $task->esperando_desde = now();
            }
        } elseif ($was === TaskStatus::Esperando) {
            $task->esperando_desde = null;
            $task->esperando_a = null;
        }

        // «Resuelta» e «Implementada» cuentan como resueltas: pasar de una a otra conserva `resuelta_en` y `resuelta_por`.
        // «Cancelada» también cierra la tarea, pero no la resuelve.
        $resolvedStatuses = [TaskStatus::Resuelta, TaskStatus::Implementada];

        if (in_array($task->estado, $resolvedStatuses, true)) {
            $task->resuelta_en ??= now();

            // Solo al resolverla: quien la implementa después no es quien la resolvió.
            if (! in_array($was, $resolvedStatuses, true)) {
                $task->resuelta_por ??= auth()->id();
            }
        } elseif ($was?->isClosed() || $task->estado === TaskStatus::Cancelada) {
            $task->resuelta_en = null;
            $task->resuelta_por = null;
            $task->resuelta_por_nombre = null;
        }

        if ($task->estado === TaskStatus::Implementada && $was !== TaskStatus::Implementada) {
            $task->implementada_en = now();
        } elseif ($task->estado !== TaskStatus::Implementada && $was === TaskStatus::Implementada) {
            $task->implementada_en = null;
        }
    }
}
