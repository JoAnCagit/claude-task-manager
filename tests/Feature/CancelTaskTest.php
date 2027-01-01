<?php

use App\Enums\TaskStatus;
use App\Filament\Pages\TaskBoard;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $project = Project::create(['organization_id' => $this->org->id, 'codigo' => 'TIE', 'nombre' => 'Tienda online', 'estado' => 'activo']);

    $this->make = fn (array $attributes = []): Task => Task::create([
        'organization_id' => $this->org->id, 'project_id' => $project->id, 'titulo' => 'Recibir logo', ...$attributes,
    ]);
    $this->enterPanel = function (): void {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('admin');
        Filament::setTenant($this->org);
    };
});

it('cancelar cierra la tarea con su motivo, sin darla por resuelta', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Esperando, 'esperando_a' => 'Cliente', 'fecha_limite' => now()->subDay()]);

    $this->artisan('tasks:cancel', ['tarea' => 'TIE-1', 'motivo' => ' Fusionada con TIE-2 '])->assertSuccessful();

    expect($task->refresh())
        ->estado->toBe(TaskStatus::Cancelada)
        ->solucion->toBe('Fusionada con TIE-2')
        ->resuelta_en->toBeNull()
        ->esperando_a->toBeNull()
        ->isOverdue()->toBeFalse()
        ->and(Task::active()->count())->toBe(0);
});

it('no toca tareas cerradas, inexistentes ni motivos vacíos', function (): void {
    $closed = ($this->make)(['estado' => TaskStatus::Resuelta, 'solucion' => 'Original']);
    $open = ($this->make)();

    $this->artisan('tasks:cancel', ['tarea' => $closed->id, 'motivo' => 'X'])->assertFailed();
    $this->artisan('tasks:cancel', ['tarea' => 'TIE-99', 'motivo' => 'X'])->assertFailed();
    $this->artisan('tasks:cancel', ['tarea' => $open->id, 'motivo' => '  '])->assertFailed();

    expect($closed->fresh())->estado->toBe(TaskStatus::Resuelta)->solucion->toBe('Original')
        ->and($open->fresh()->estado)->toBe(TaskStatus::Pendiente);
});

it('pasar una resuelta o implementada a cancelada quita sus fechas, y resolverla después las repone', function (TaskStatus $from): void {
    $task = ($this->make)(['estado' => $from]);

    $task->update(['estado' => TaskStatus::Cancelada]);
    expect($task->fresh())->resuelta_en->toBeNull()->implementada_en->toBeNull();

    $task->update(['estado' => TaskStatus::Resuelta]);
    expect($task->fresh()->resuelta_en)->not->toBeNull();
})->with([TaskStatus::Resuelta, TaskStatus::Implementada]);

it('cancela por la API y responde 409 si ya estaba cerrada', function (): void {
    $this->withToken(ApiToken::issue(User::factory()->create(), 'Portátil'));
    $task = ($this->make)();

    $this->putJson('/api/v1/tareas/TIE-1/cancelacion', ['motivo' => ' '])->assertUnprocessable()->assertJsonValidationErrors('motivo');
    $this->putJson('/api/v1/tareas/TIE-1/cancelacion', ['motivo' => 'Duplicada'])->assertOk()->assertJsonPath('data.estado', 'cancelada');
    $this->putJson('/api/v1/tareas/TIE-1/cancelacion', ['motivo' => 'Otra'])
        ->assertConflict()
        ->assertJsonPath('message', 'La tarea TIE-1 ya está «Cancelada».');

    expect($task->refresh()->solucion)->toBe('Duplicada');
});

it('se cancela desde la tabla indicando el motivo', function (): void {
    ($this->enterPanel)();
    $task = ($this->make)();

    Livewire::test(ListTasks::class)
        ->callAction(TestAction::make('cancelar')->table($task), ['motivo' => ''])
        ->assertHasFormErrors(['motivo' => 'required']);
    expect($task->fresh()->estado)->toBe(TaskStatus::Pendiente);

    Livewire::test(ListTasks::class)
        ->callAction(TestAction::make('cancelar')->table($task), ['motivo' => 'Descartada'])
        ->assertHasNoFormErrors();
    expect($task->fresh())->estado->toBe(TaskStatus::Cancelada)->solucion->toBe('Descartada');
});

it('la ficha muestra el motivo de la cancelación', function (): void {
    ($this->enterPanel)();
    $task = ($this->make)();
    $task->cancel('Fusionada con TIE-2');

    Livewire::test(ListTasks::class)
        ->set('activeTab', 'cancelada')
        ->mountAction(TestAction::make('view')->table($task))
        ->assertMountedActionModalSee(['Cancelación', 'Motivo', 'Fusionada con TIE-2'])
        ->assertMountedActionModalDontSee(['Resolución', 'Tiempo de resolución']);
});

it('marcar como implementadas en lote no toca las canceladas', function (): void {
    ($this->enterPanel)();
    $canceled = ($this->make)(['estado' => TaskStatus::Cancelada]);
    $resolved = ($this->make)(['estado' => TaskStatus::Resuelta]);

    Livewire::test(ListTasks::class)
        ->set('activeTab', 'todas')
        ->selectTableRecords([$canceled->id, $resolved->id])
        ->callAction(TestAction::make('implementar')->table()->bulk());

    expect($canceled->fresh()->estado)->toBe(TaskStatus::Cancelada)
        ->and($resolved->fresh()->estado)->toBe(TaskStatus::Implementada);
});

it('el tablero no tiene columna de canceladas', function (): void {
    expect(TaskBoard::columns())->not->toContain(TaskStatus::Cancelada);
});
