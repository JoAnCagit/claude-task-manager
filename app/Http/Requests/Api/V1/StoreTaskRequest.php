<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'proyecto' => ['required', 'string', 'max:255'],
            'titulo' => ['required', 'string', 'max:255'],
            'tipo' => ['nullable', Rule::enum(TaskType::class)],
            'prioridad' => ['nullable', Rule::enum(TaskPriority::class)],
            'estado' => ['nullable', Rule::enum(TaskStatus::class)],
            'limite' => ['nullable', 'date'],
            'esperando_a' => ['nullable', 'required_if:estado,'.TaskStatus::Esperando->value, 'string', 'max:'.ResolveTaskRequest::MAX_TEXT],
            'descripcion' => ['nullable', 'string', 'max:'.ResolveTaskRequest::MAX_TEXT],
            'simular' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tipo' => 'Tipo no válido. Usa: '.$this->values(TaskType::cases()).'.',
            'prioridad' => 'Prioridad no válida. Usa: '.$this->values(TaskPriority::cases()).'.',
            'estado' => 'Estado no válido. Usa: '.$this->values(TaskStatus::cases()).'.',
            'esperando_a.required_if' => 'Con el estado «esperando» hay que indicar --esperando-a.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['titulo' => 'título', 'limite' => 'fecha límite', 'descripcion' => 'descripción', 'esperando_a' => 'esperando a'];
    }

    /**
     * Atributos de la tarea, con los mismos valores por defecto que `tasks:create`.
     *
     * @return array<string, mixed>
     */
    public function taskAttributes(): array
    {
        $project = Project::findByReferenceOrFail($this->validated('proyecto'), Project::query()->accessible());
        $status = $this->enum('estado', TaskStatus::class) ?? TaskStatus::Pendiente;

        return [
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'titulo' => $this->validated('titulo'),
            'tipo' => $this->enum('tipo', TaskType::class) ?? TaskType::Funcionalidad,
            'prioridad' => $this->enum('prioridad', TaskPriority::class) ?? TaskPriority::Normal,
            'estado' => $status,
            'fecha_limite' => $this->filled('limite') ? Carbon::parse($this->validated('limite'), config('app.timezone')) : null,
            'esperando_a' => $status === TaskStatus::Esperando ? $this->validated('esperando_a') : null,
            'descripcion' => $this->validated('descripcion'),
        ];
    }

    /**
     * @param  array<int, TaskType|TaskPriority|TaskStatus>  $cases
     */
    private function values(array $cases): string
    {
        return collect($cases)->map(fn ($case): string => $case->value)->implode(', ');
    }
}
