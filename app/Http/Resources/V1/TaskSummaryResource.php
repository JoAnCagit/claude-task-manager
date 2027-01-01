<?php

namespace App\Http\Resources\V1;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fila de un listado de tareas. Las fechas van en la zona horaria de la aplicación.
 *
 * @mixin Task
 */
class TaskSummaryResource extends JsonResource
{
    public const DATE_TIME = 'Y-m-d H:i';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'codigo' => $this->codigo,
            'proyecto' => $this->project->nombre,
            'titulo' => $this->titulo,
            'tipo' => $this->tipo,
            'prioridad' => $this->prioridad,
            'estado' => $this->estado,
            'fecha_inicio' => $this->fecha_inicio?->format('Y-m-d'),
            'dias' => $this->ageDays(),
            'fecha_limite' => $this->fecha_limite?->format('Y-m-d'),
            'vencida' => $this->isOverdue(),
            'esperando_a' => $this->esperando_a,
            'tiene_descripcion' => filled($this->descripcion),
            'total_capturas' => count($this->imagenes ?? []),
            'resuelta_en' => $this->when($this->estado->isClosed(), fn (): ?string => $this->resuelta_en?->format(self::DATE_TIME)),
            'resuelta_por' => $this->when($this->estado->isClosed(), fn (): ?string => $this->resolverName()),
            'solucion' => $this->when($this->estado->isClosed(), $this->solucion),
        ];
    }
}
