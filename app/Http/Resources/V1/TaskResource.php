<?php

namespace App\Http\Resources\V1;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Detalle completo de una tarea. Las fechas van en la zona horaria de la aplicación.
 *
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $format = TaskSummaryResource::DATE_TIME;

        return [
            'codigo' => $this->codigo,
            'proyecto' => $this->project->nombre,
            'organizacion' => $this->organization->nombre,
            'titulo' => $this->titulo,
            'tipo' => $this->tipo,
            'prioridad' => $this->prioridad,
            'estado' => $this->estado,
            'fecha_inicio' => $this->fecha_inicio?->format('Y-m-d'),
            'fecha_limite' => $this->fecha_limite?->format('Y-m-d'),
            'vencida' => $this->isOverdue(),
            'esperando_a' => $this->esperando_a,
            'esperando_desde' => $this->esperando_desde?->format('Y-m-d'),
            'resuelta_en' => $this->resuelta_en?->format($format),
            'resuelta_por' => $this->resolverName(),
            'creada' => $this->created_at?->format($format),
            'actualizada' => $this->updated_at?->format($format),
            'descripcion' => $this->descripcion,
            'causa' => $this->causa,
            'solucion' => $this->solucion,
            // La skill las descarga de una en una: …/tareas/{codigo}/capturas/{numero}.
            'total_capturas' => count($this->imagenes ?? []),
        ];
    }
}
