<?php

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('un usuario atiende todas las organizaciones activas y ninguna inactiva', function () {
    $user = User::factory()->create();
    $first = Organization::create(['nombre' => 'Primera', 'color' => '#2563EB']);
    $second = Organization::create(['nombre' => 'Segunda', 'color' => '#DC2626']);
    $inactive = Organization::create(['nombre' => 'Inactiva', 'color' => '#999999', 'activa' => false]);

    expect($user->getTenants(Filament::getPanel('admin'))->pluck('id')->sort()->values()->all())
        ->toBe([$first->id, $second->id]);
    expect($user->canAccessTenant($first))->toBeTrue();
    expect($user->canAccessTenant($second))->toBeTrue();
    expect($user->canAccessTenant($inactive))->toBeFalse();
});

test('las tareas no mezclan organizaciones', function () {
    $first = Organization::create(['nombre' => 'Primera', 'color' => '#2563EB']);
    $second = Organization::create(['nombre' => 'Segunda', 'color' => '#DC2626']);

    $projectA = Project::create(['organization_id' => $first->id, 'nombre' => 'A', 'estado' => 'activo']);
    $projectB = Project::create(['organization_id' => $second->id, 'nombre' => 'B', 'estado' => 'activo']);

    Task::create(['organization_id' => $first->id, 'project_id' => $projectA->id, 'titulo' => 'Tarea A']);
    Task::create(['organization_id' => $second->id, 'project_id' => $projectB->id, 'titulo' => 'Tarea B']);

    expect($first->tasks()->pluck('titulo')->all())->toBe(['Tarea A']);
    expect($second->tasks()->pluck('titulo')->all())->toBe(['Tarea B']);
});
