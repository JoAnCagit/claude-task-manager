<?php

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto A', 'estado' => 'activo']);
    $this->make = fn (array $a = []) => Task::create($a + [
        'organization_id' => $this->org->id, 'project_id' => $this->project->id, 'titulo' => 'Tarea',
    ]);
});

it('una tarea nueva es pendiente y de prioridad normal', function (): void {
    $task = ($this->make)()->fresh();

    expect($task->estado)->toBe(TaskStatus::Pendiente)->and($task->prioridad->value)->toBe('normal');
});

it('esperando exige indicar a quién o de qué depende', function (): void {
    expect(fn () => ($this->make)(['estado' => TaskStatus::Esperando]))->toThrow(ValidationException::class);
});

it('al pasar a esperando guarda desde cuándo y al salir lo limpia', function (): void {
    $task = ($this->make)();

    $task->update(['estado' => TaskStatus::Esperando, 'esperando_a' => 'Respuesta del cliente']);
    expect($task->fresh()->esperando_desde)->not->toBeNull();

    $task->update(['estado' => TaskStatus::EnCurso]);
    expect($task->fresh()->esperando_a)->toBeNull()->and($task->fresh()->esperando_desde)->toBeNull();
});

it('resume en una línea una lista de esperando a, sin viñetas ni líneas vacías', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Esperando, 'esperando_a' => "- Logo del cliente\r\n\n* Textos de la portada\n• Acceso al hosting  "]);

    expect($task->waitingForSummary())->toBe('Logo del cliente, Textos de la portada, Acceso al hosting');
});

it('resolver guarda la fecha de resolución y reabrir la quita', function (): void {
    $task = ($this->make)();

    $task->update(['estado' => TaskStatus::Resuelta]);
    expect($task->fresh()->resuelta_en)->not->toBeNull();

    $task->update(['estado' => TaskStatus::Pendiente]);
    expect($task->fresh()->resuelta_en)->toBeNull();
});

it('la base de datos no admite un proyecto de otra organización', function (): void {
    $other = Organization::create(['nombre' => 'Org B', 'color' => '#2563EB', 'activa' => true]);
    $foreign = Project::create(['organization_id' => $other->id, 'nombre' => 'Ajeno', 'estado' => 'activo']);

    // Lo impide la FK compuesta (project_id, organization_id) → projects(id, organization_id).
    expect(fn () => ($this->make)(['project_id' => $foreign->id]))->toThrow(QueryException::class);
});

it('las atrasadas son las no resueltas con fecha pasada', function (): void {
    ($this->make)(['titulo' => 'Atrasada', 'fecha_limite' => now()->subDay()]);
    ($this->make)(['titulo' => 'Resuelta', 'estado' => TaskStatus::Resuelta, 'fecha_limite' => now()->subDay()]);
    ($this->make)(['titulo' => 'Futura', 'fecha_limite' => now()->addDay()]);

    expect(Task::overdue()->pluck('titulo')->all())->toBe(['Atrasada']);
});

it('detecta las tareas que llevan esperando más de los días configurados', function (): void {
    config(['tasks.waiting_alert_after_days' => 3]);
    ($this->make)(['titulo' => 'Vieja', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Ana', 'esperando_desde' => now()->subDays(4)]);
    ($this->make)(['titulo' => 'Reciente', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Ana', 'esperando_desde' => now()->subDay()]);

    expect(Task::waitingTooLong()->pluck('titulo')->all())->toBe(['Vieja']);
});

it('una tarea sin fecha de inicio empieza hoy', function (): void {
    $task = ($this->make)()->fresh();

    expect($task->fecha_inicio->toDateString())->toBe(now()->toDateString())
        ->and($task->ageDays())->toBe(0);
});

it('la antigüedad cuenta los días desde la fecha de inicio', function (): void {
    $task = ($this->make)(['fecha_inicio' => now()->subDays(10)->toDateString()])->fresh();

    expect($task->ageDays())->toBe(10);
});

it('una tarea resuelta deja de envejecer: cuenta hasta que se resolvió', function (): void {
    $task = ($this->make)(['fecha_inicio' => now()->subDays(10)->toDateString()]);

    $this->travel(-4)->days();
    $task->update(['estado' => TaskStatus::Resuelta]);
    $this->travelBack();

    expect($task->fresh()->ageDays())->toBe(6);
});

it('una tarea nueva es una funcionalidad salvo que se indique otro tipo', function (): void {
    expect(($this->make)()->fresh()->tipo)->toBe(TaskType::Funcionalidad)
        ->and(($this->make)(['tipo' => TaskType::Correccion])->fresh()->tipo)->toBe(TaskType::Correccion);
});

it('implementar conserva cuándo se resolvió y guarda cuándo se aplicó en producción', function (): void {
    $task = ($this->make)(['fecha_limite' => now()->subDay()]);
    $task->update(['estado' => TaskStatus::Resuelta]);
    $resuelta = $task->fresh()->resuelta_en;

    $this->travel(2)->days();
    $task->update(['estado' => TaskStatus::Implementada]);
    $task = $task->fresh();

    expect($task->resuelta_en->equalTo($resuelta))->toBeTrue()
        ->and($task->implementada_en)->not->toBeNull()
        ->and($task->isOverdue())->toBeFalse()
        ->and(Task::active()->count())->toBe(0)
        ->and(Task::overdue()->count())->toBe(0);

    $task->update(['estado' => TaskStatus::Resuelta]);
    expect($task->fresh()->implementada_en)->toBeNull()->and($task->fresh()->resuelta_en)->not->toBeNull();

    $task->update(['estado' => TaskStatus::EnCurso]);
    expect($task->fresh()->resuelta_en)->toBeNull();
});
