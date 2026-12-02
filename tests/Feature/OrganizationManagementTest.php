<?php

use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Models\Organization;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->organization = Organization::create([
        'nombre' => 'Organización activa',
        'color' => '#2563EB',
    ]);

    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->organization);
});

test('se pueden crear y editar organizaciones', function () {
    Livewire::test(ListOrganizations::class)
        ->callAction('create', ['nombre' => 'Nueva organización', 'color' => '#D97706'])
        ->assertHasNoActionErrors();

    $newOrganization = Organization::query()
        ->where('nombre', 'Nueva organización')
        ->firstOrFail();

    expect($this->user->canAccessTenant($newOrganization))->toBeTrue();

    Livewire::test(ListOrganizations::class)
        ->callAction(TestAction::make('edit')->table($newOrganization), ['nombre' => 'Organización renombrada'])
        ->assertHasNoActionErrors();

    expect($newOrganization->fresh()->nombre)->toBe('Organización renombrada');
});

test('el listado muestra todas las organizaciones, también las de otros usuarios', function () {
    $otherOrganization = Organization::create([
        'nombre' => 'Otra organización',
        'color' => '#DC2626',
    ]);

    Livewire::test(ListOrganizations::class)
        ->assertCanSeeTableRecords([$this->organization, $otherOrganization]);
});

test('el panel ofrece las páginas para listar y crear organizaciones', function () {
    $this->get("/admin/organizacion/{$this->organization->id}/organizations")
        ->assertOk()
        ->assertSee('Crear organización');

    $this->get("/admin/organizacion/{$this->organization->id}/organizations")
        ->assertOk();
});
