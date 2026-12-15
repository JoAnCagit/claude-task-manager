<?php

namespace App\Http\Resources\V1;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Project */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'codigo' => $this->codigo,
            'id' => $this->id,
            'nombre' => $this->nombre,
            'carpeta' => $this->carpeta,
            'estado' => $this->estado,
            'organizacion' => $this->organization->nombre,
            'tareas_abiertas' => $this->whenCounted('abiertas'),
        ];
    }
}
