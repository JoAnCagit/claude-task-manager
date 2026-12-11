<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $org->id, 'nombre' => 'Tienda online', 'estado' => 'activo']);
});

it('crea la tarea con valores por defecto y fecha de inicio puesta por el observer', function (): void {
    $this->artisan('tasks:create', ['proyecto' => $this->project->id, 'titulo' => '  Exportar a Excel  '])->assertSuccessful();

    $task = Task::query()->sole();
    expect($task->titulo)->toBe('Exportar a Excel')
        ->and($task->project_id)->toBe($this->project->id)
        ->and($task->organization_id)->toBe($this->project->organization_id)
        ->and($task->tipo)->toBe(TaskType::Funcionalidad)
        ->and($task->prioridad)->toBe(TaskPriority::Normal)
        ->and($task->estado)->toBe(TaskStatus::Pendiente)
        ->and($task->fecha_inicio->isToday())->toBeTrue();
});

it('guarda tipo, prioridad, fecha límite y descripción indicados', function (): void {
    $this->artisan('tasks:create', [
        'proyecto' => 'tienda ONLINE',
        'titulo' => 'Revisar permisos',
        '--tipo' => 'mantenimiento',
        '--prioridad' => 'alta',
        '--limite' => '2026-12-31 18:00',
        '--descripcion' => 'Origen: reunión del 2026-12-09',
    ])->assertSuccessful();

    $task = Task::query()->sole();
    expect($task->tipo)->toBe(TaskType::Mantenimiento)
        ->and($task->prioridad)->toBe(TaskPriority::Alta)
        ->and($task->fecha_limite->format('Y-m-d H:i'))->toBe('2026-12-31 18:00')
        ->and($task->descripcion)->toBe('Origen: reunión del 2026-12-09');
});

it('crea la tarea en espera y el observer anota desde cuándo', function (): void {
    $this->artisan('tasks:create', [
        'proyecto' => $this->project->id,
        'titulo' => 'Recibir logo',
        '--estado' => 'esperando',
        '--esperando-a' => 'Cliente',
    ])->assertSuccessful();

    expect(Task::query()->sole())
        ->estado->toBe(TaskStatus::Esperando)
        ->esperando_a->toBe('Cliente')
        ->esperando_desde->not->toBeNull();
});

it('con --dry-run no escribe nada', function (): void {
    $this->artisan('tasks:create', ['proyecto' => $this->project->id, 'titulo' => 'Prueba', '--dry-run' => true])
        ->expectsOutputToContain('[simulación]')
        ->assertSuccessful();

    expect(Task::query()->count())->toBe(0);
});

it('rechaza entradas no válidas sin crear nada', function (array $arguments): void {
    $this->artisan('tasks:create', ['proyecto' => $this->project->id, 'titulo' => 'Tarea', ...$arguments])->assertFailed();

    expect(Task::query()->count())->toBe(0);
})->with([
    'tipo desconocido' => [['--tipo' => 'magia']],
    'prioridad desconocida' => [['--prioridad' => 'urgentisima']],
    'estado desconocido' => [['--estado' => 'olvidada']],
    'fecha límite ilegible' => [['--limite' => 'cuando pueda']],
    'esperando sin esperando-a' => [['--estado' => 'esperando']],
    'título vacío' => [['titulo' => '   ']],
]);

it('rechaza un proyecto inexistente o ambiguo', function (): void {
    Project::create(['organization_id' => $this->project->organization_id, 'nombre' => 'Tienda mayorista', 'estado' => 'activo']);

    $this->artisan('tasks:create', ['proyecto' => 'Blog', 'titulo' => 'X'])->assertFailed();
    $this->artisan('tasks:create', ['proyecto' => 'Tienda', 'titulo' => 'X'])
        ->expectsOutputToContain('coincide con varios proyectos')
        ->assertFailed();

    expect(Task::query()->count())->toBe(0);
});
