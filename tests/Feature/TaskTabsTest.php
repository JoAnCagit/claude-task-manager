<?php

use App\Enums\TaskStatus;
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
    $org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $project = Project::create(['organization_id' => $org->id, 'nombre' => 'Proyecto A', 'estado' => 'activo']);

    foreach ([TaskStatus::Pendiente, TaskStatus::Pendiente, TaskStatus::EnCurso, TaskStatus::Resuelta, TaskStatus::Implementada] as $i => $status) {
        Task::create([
            'organization_id' => $org->id,
            'project_id' => $project->id,
            'titulo' => "Tarea {$i}",
            'estado' => $status,
            'prioridad' => 'alta',
        ]);
    }

    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');
    Filament::setTenant($org);
});

it('abre por defecto en "Sin resolver" mostrando solo las tareas abiertas', function (): void {
    $component = Livewire::test(ListTasks::class);

    expect($component->instance()->activeTab)->toBe('sin-resolver')
        ->and($component->instance()->getTableRecords())->toHaveCount(3);
});

it('muestra la cantidad de cada pestaña', function (): void {
    $tabs = Livewire::test(ListTasks::class)->instance()->getTabs();

    expect(array_keys($tabs))->toBe(['sin-resolver', 'pendiente', 'esperando', 'en curso', 'resuelta', 'implementada', 'cancelada', 'todas'])
        ->and(collect($tabs)->map(fn ($tab) => $tab->getBadge())->all())->toBe([
            'sin-resolver' => '3', 'pendiente' => '2', 'esperando' => '0', 'en curso' => '1',
            'resuelta' => '1', 'implementada' => '1', 'cancelada' => '0', 'todas' => '5',
        ]);
});

it('filtra por estado y por todas', function (): void {
    Livewire::test(ListTasks::class)->set('activeTab', 'resuelta')
        ->assertCountTableRecords(1)
        ->set('activeTab', 'todas')
        ->assertCountTableRecords(5);
});

it('recalcula las cantidades al cambiar de proyecto', function (): void {
    $otro = Project::create(['organization_id' => Filament::getTenant()->id, 'nombre' => 'Proyecto B', 'estado' => 'activo']);
    Task::create([
        'organization_id' => $otro->organization_id,
        'project_id' => $otro->id,
        'titulo' => 'Tarea B',
        'estado' => TaskStatus::Pendiente,
        'prioridad' => 'alta',
    ]);

    $component = Livewire::test(ListTasks::class);

    expect($component->instance()->getCachedTabs()['todas']->getBadge())->toBe('6');

    $component->set('projectId', (string) $otro->id);

    expect($component->instance()->getCachedTabs()['todas']->getBadge())->toBe('1');
});

it('pinta las pestañas en la cabecera, antes del botón Crear tarea', function (): void {
    $html = Livewire::test(ListTasks::class)->html();

    expect(strpos($html, 'Sin resolver'))->toBeLessThan(strpos($html, 'Crear tarea'))
        ->and(substr_count($html, 'Sin resolver'))->toBe(1);
});
