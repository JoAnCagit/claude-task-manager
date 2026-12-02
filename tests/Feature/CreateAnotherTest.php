<?php

use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto A', 'estado' => 'activo']);

    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->org);
});

dataset('formularios', [
    'proyectos' => fn () => [ListProjects::class, fn () => ['nombre' => 'X', 'estado' => 'activo'], Project::class, 'nombre'],
    'tareas' => fn () => [ListTasks::class, fn () => ['titulo' => 'X', 'project_id' => test()->project->id, 'estado' => 'pendiente', 'prioridad' => 'alta'], Task::class, 'titulo'],
    'organizaciones' => fn () => [ListOrganizations::class, fn () => ['nombre' => 'X', 'color' => '#ff0000', 'activa' => true], Organization::class, 'nombre'],
]);

it('"Guardar y crear otro" envía el formulario en lugar de abrir otro modal', function (string $page, Closure $data, string $model, string $field): void {
    $component = Livewire::test($page)->mountAction('create');

    // El botón debe enviar el formulario (callMountedAction), no volver a montar la acción.
    $another = collect($component->instance()->getMountedAction()->getModalFooterActions())
        ->first(fn ($action) => $action->getLabel() === 'Guardar y crear otro');
    expect($another)->not->toBeNull()
        ->and($another->getLivewireClickHandler())->toContain('callMountedAction');

    $base = $model::withoutGlobalScopes()->count();
    foreach (['A', 'B', 'C'] as $name) {
        $component->setActionData([...$data(), $field => $name])->callMountedAction(['another' => true]);
    }

    expect($model::withoutGlobalScopes()->count())->toBe($base + 3)
        ->and($component->instance()->mountedActions)->toHaveCount(1);
})->with('formularios');

it('al crear una tarea con la lista filtrada por proyecto, el proyecto sale seleccionado', function (): void {
    $otro = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto B', 'estado' => 'activo']);

    $component = Livewire::withQueryParams(['proyecto' => (string) $otro->id])
        ->test(ListTasks::class)
        ->mountAction('create')
        ->assertActionDataSet(['project_id' => $otro->id, 'estado' => 'pendiente']);

    // Tras "Guardar y crear otro" sigue seleccionado.
    $component->setActionData(['titulo' => 'Una'])->callMountedAction(['another' => true])
        ->assertActionDataSet(['project_id' => $otro->id, 'titulo' => null]);

    expect(Task::withoutGlobalScopes()->where('titulo', 'Una')->value('project_id'))->toBe($otro->id);

    // Sin filtro (ni proyecto recordado), el proyecto queda vacío.
    session()->forget('tareas.proyecto.'.$this->org->id);
    Livewire::withQueryParams([])->test(ListTasks::class)->mountAction('create')->assertActionDataSet(['project_id' => null]);
});

it('recuerda el proyecto filtrado al volver a la página de tareas', function (): void {
    $otro = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto B', 'estado' => 'activo']);

    Livewire::withQueryParams([])->test(ListTasks::class)
        ->assertSet('projectId', null)
        ->set('projectId', (string) $otro->id);

    Livewire::withQueryParams([])->test(ListTasks::class)->assertSet('projectId', (string) $otro->id)
        ->set('projectId', '');

    Livewire::withQueryParams([])->test(ListTasks::class)->assertSet('projectId', null);

    // La URL manda sobre lo recordado.
    Livewire::withQueryParams(['proyecto' => (string) $this->project->id])->test(ListTasks::class)
        ->assertSet('projectId', (string) $this->project->id);

    // Un proyecto borrado ya no se recupera.
    $otro->forceDelete();
    session(['tareas.proyecto.'.$this->org->id => (string) $otro->id]);
    Livewire::withQueryParams([])->test(ListTasks::class)->assertSet('projectId', null);
});
