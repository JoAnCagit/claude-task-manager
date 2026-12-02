<?php

use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->a = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->b = Organization::create(['nombre' => 'Org B', 'color' => '#2563EB', 'activa' => true]);
    $this->inactive = Organization::create(['nombre' => 'Org Inactiva', 'color' => '#999999', 'activa' => false]);
});

it('lista todas las organizaciones, no solo la activa, incluidas las inactivas', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->a);

    $this->get("/admin/organizacion/{$this->a->id}/organizations")
        ->assertOk()->assertSee('Org A')->assertSee('Org B')->assertSee('Org Inactiva');
});

it('la lista de organizaciones no se reduce al cambiar de organización activa', function (): void {
    $this->actingAs($this->user);

    foreach ([$this->a, $this->b] as $current) {
        $this->get("/admin/organizacion/{$current->id}/organizations")->assertOk()->assertSee('Org A')->assertSee('Org B');
    }
});

it('una organización recién creada y activa queda disponible para cualquier usuario', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->a);

    Livewire::test(ListOrganizations::class)
        ->callAction('create', ['nombre' => 'Nueva', 'color' => '#ff0000', 'activa' => true])
        ->assertHasNoActionErrors();

    $nueva = Organization::where('nombre', 'Nueva')->firstOrFail();

    expect($this->user->canAccessTenant($nueva))->toBeTrue();
    expect(User::factory()->create()->canAccessTenant($nueva))->toBeTrue();
});

it('puede editar una organización inactiva', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->a);

    Livewire::test(ListOrganizations::class)
        ->callAction(TestAction::make('edit')->table($this->inactive), ['nombre' => 'Org Inactiva 2'])
        ->assertHasNoActionErrors();

    expect($this->inactive->fresh()->nombre)->toBe('Org Inactiva 2');
});

it('permite ver las organizaciones eliminadas y eliminarlas definitivamente', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->a);
    $this->b->delete();

    Livewire::test(ListOrganizations::class)
        ->assertCanNotSeeTableRecords([$this->b])
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$this->b])
        ->callAction(TestAction::make('forceDelete')->table($this->b));

    expect(Organization::withTrashed()->find($this->b->id))->toBeNull();
});

it('recuerda la última página y la reabre al entrar al panel y al cambiar de organización', function (): void {
    $this->actingAs($this->user);

    $this->get("/admin/organizacion/{$this->a->id}/tasks")->assertOk()->assertCookie('ultima_pagina', 'tasks');

    $this->withCookie('ultima_pagina', 'tasks')
        ->get("/admin/organizacion/{$this->b->id}")
        ->assertRedirectContains("/admin/organizacion/{$this->b->id}/tasks");

    $this->withCookie('ultima_pagina', 'tasks')->get("/admin/organizacion/{$this->a->id}/tasks")
        ->assertSee("/admin/organizacion/{$this->b->id}/tasks");
});

it('muestra la cantidad de proyectos de cada organización, no solo de la activa', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->a);

    Project::create(['organization_id' => $this->a->id, 'nombre' => 'A1']);
    Project::create(['organization_id' => $this->b->id, 'nombre' => 'B1']);
    Project::create(['organization_id' => $this->b->id, 'nombre' => 'B2']);
    Project::create(['organization_id' => $this->b->id, 'nombre' => 'B3'])->delete();

    // Activa el scope de tenencia como en una petición real (lo hace el middleware del panel).
    // Va después de crear los proyectos: con él activo, Filament los asignaría a la organización actual.
    Filament::getPanel('admin')->bootTenancy();

    Livewire::test(ListOrganizations::class)
        ->assertTableColumnStateSet('projects_count', 1, $this->a)
        ->assertTableColumnStateSet('projects_count', 2, $this->b)
        ->assertTableColumnStateSet('projects_count', 0, $this->inactive);
});
