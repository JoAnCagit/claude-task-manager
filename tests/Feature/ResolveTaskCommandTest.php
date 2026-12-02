<?php

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $project = Project::create(['organization_id' => $org->id, 'nombre' => 'Tienda online', 'estado' => 'activo']);

    $this->make = fn (array $attributes = []): Task => Task::create([
        'organization_id' => $org->id, 'project_id' => $project->id, 'titulo' => 'Optimizar búsqueda', ...$attributes,
    ]);
});

it('marca la tarea como resuelta y guarda causa y solución sin tocar la descripción', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::EnCurso, 'descripcion' => "Está muy lenta.\n"]);

    $this->artisan('tasks:resolve', [
        'tarea' => $task->id,
        'solucion' => '  Índice FULLTEXT en logs.text  ',
        '--causa' => 'La búsqueda usaba LIKE sin índice',
    ])->assertSuccessful();

    $task->refresh();
    expect($task->estado)->toBe(TaskStatus::Resuelta)
        ->and($task->resuelta_en)->not->toBeNull()
        ->and($task->descripcion)->toBe("Está muy lenta.\n")
        ->and($task->causa)->toBe('La búsqueda usaba LIKE sin índice')
        ->and($task->solucion)->toBe('Índice FULLTEXT en logs.text');
});

it('sin causa, guarda solo la solución', function (): void {
    $task = ($this->make)();

    $this->artisan('tasks:resolve', ['tarea' => $task->id, 'solucion' => 'Hecho.', '--causa' => '  '])->assertSuccessful();

    expect($task->fresh())->causa->toBeNull()->solucion->toBe('Hecho.');
});

it('al resolver una tarea en espera, limpia a quién se esperaba', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Esperando, 'esperando_a' => 'Webhook de n8n']);

    $this->artisan('tasks:resolve', ['tarea' => $task->id, 'solucion' => 'Hecho.'])->assertSuccessful();

    expect($task->fresh())->esperando_a->toBeNull()->esperando_desde->toBeNull();
});

it('no toca tareas cerradas, inexistentes ni soluciones vacías', function (): void {
    $cerrada = ($this->make)(['estado' => TaskStatus::Implementada, 'solucion' => 'Original']);
    $abierta = ($this->make)();

    $this->artisan('tasks:resolve', ['tarea' => $cerrada->id, 'solucion' => 'Otra vez'])->assertFailed();
    $this->artisan('tasks:resolve', ['tarea' => 999999, 'solucion' => 'X'])->assertFailed();
    $this->artisan('tasks:resolve', ['tarea' => $abierta->id, 'solucion' => '   '])->assertFailed();

    expect($cerrada->fresh())->estado->toBe(TaskStatus::Implementada)->solucion->toBe('Original')
        ->and($abierta->fresh())->estado->toBe(TaskStatus::Pendiente)->solucion->toBeNull();
});
