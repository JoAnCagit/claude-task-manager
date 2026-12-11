<?php

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\Pages\ListTasks;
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
    $this->actingAs(User::factory()->create());
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto A', 'estado' => 'activo']);

    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->org);

    $this->make = fn (array $attributes = []): Task => Task::create([
        'organization_id' => $this->org->id, 'project_id' => $this->project->id, 'titulo' => 'No borra', ...$attributes,
    ]);
});

it('el formulario pide causa y solución solo cuando la tarea está cerrada', function (): void {
    Livewire::test(ListTasks::class)
        ->mountAction('create')
        ->assertFormFieldVisible('descripcion')
        ->assertFormFieldHidden('causa')
        ->assertFormFieldHidden('solucion')
        ->setActionData(['estado' => TaskStatus::Resuelta->value])
        ->assertFormFieldVisible('causa')
        ->assertFormFieldVisible('solucion');
});

it('el detalle muestra la descripción y la resolución por separado', function (): void {
    $task = ($this->make)([
        'estado' => TaskStatus::Resuelta,
        'descripcion' => 'Da un error genérico.',
        'causa' => 'No admitía comodines.',
        'solucion' => 'Ahora admite contenedores.*',
    ]);

    // La pestaña por defecto («Sin resolver») oculta las cerradas.
    Livewire::test(ListTasks::class)
        ->set('activeTab', 'todas')
        ->mountAction(TestAction::make('view')->table($task))
        ->assertMountedActionModalSee(['Proyecto A', 'Fecha de inicio', 'Descripción', 'Da un error genérico.', 'Resolución', 'Causa del problema', 'No admitía comodines.', 'Solución', 'Ahora admite contenedores.*']);
});

it('sin causa ni solución, el detalle no muestra la sección de resolución', function (): void {
    $task = ($this->make)(['descripcion' => 'Pendiente de revisar.']);

    Livewire::test(ListTasks::class)
        ->mountAction(TestAction::make('view')->table($task))
        ->assertMountedActionModalSee('Pendiente de revisar.')
        ->assertMountedActionModalDontSee('Resolución');
});

it('permite cambiar el estado desde la tabla y registra la fecha de resolución', function (): void {
    $task = ($this->make)();

    Livewire::test(ListTasks::class)
        ->call('updateTableColumnState', 'estado', (string) $task->getKey(), TaskStatus::Resuelta->value);

    expect($task->fresh())
        ->estado->toBe(TaskStatus::Resuelta)
        ->resuelta_en->not->toBeNull();
});
