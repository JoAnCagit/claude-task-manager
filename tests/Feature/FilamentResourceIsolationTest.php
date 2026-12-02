<?php

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('el listado de proyectos y tareas solo muestra registros del tenant activo', function () {
    $user = User::factory()->create();
    $own = Organization::create(['nombre' => 'Organización propia', 'color' => '#2563EB']);
    $other = Organization::create(['nombre' => 'Organización ajena', 'color' => '#DC2626']);

    $ownProject = Project::create([
        'organization_id' => $own->id,
        'nombre' => 'Proyecto visible',
        'estado' => 'activo',
    ]);
    $otherProject = Project::create([
        'organization_id' => $other->id,
        'nombre' => 'Proyecto privado',
        'estado' => 'activo',
    ]);
    Task::create([
        'organization_id' => $own->id,
        'project_id' => $ownProject->id,
        'titulo' => 'Tarea visible',
        'estado' => 'pendiente',
    ]);
    Task::create([
        'organization_id' => $other->id,
        'project_id' => $otherProject->id,
        'titulo' => 'Tarea privada',
        'estado' => 'pendiente',
    ]);

    $this->actingAs($user)
        ->get("/admin/organizacion/{$own->id}/projects")
        ->assertOk()
        ->assertSee('Proyecto visible')
        ->assertDontSee('Proyecto privado');

    $this->actingAs($user)
        ->get("/admin/organizacion/{$own->id}/tasks")
        ->assertOk()
        ->assertSee('Tarea visible')
        ->assertDontSee('Tarea privada');
});

test('el panel niega el acceso a una organización inactiva', function () {
    $user = User::factory()->create();
    $organization = Organization::create([
        'nombre' => 'Organización inactiva',
        'color' => '#DC2626',
        'activa' => false,
    ]);

    $this->actingAs($user)
        ->get("/admin/organizacion/{$organization->id}/tasks")
        ->assertNotFound();
});

test('los listados con modal de creación se cargan dentro del tenant', function () {
    $user = User::factory()->create();
    $organization = Organization::create([
        'nombre' => 'Organización propia',
        'color' => '#2563EB',
    ]);

    $this->actingAs($user)
        ->get("/admin/organizacion/{$organization->id}/projects")
        ->assertOk();

    $this->actingAs($user)
        ->get("/admin/organizacion/{$organization->id}/tasks")
        ->assertOk();
});
