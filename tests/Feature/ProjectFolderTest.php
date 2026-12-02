<?php

use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);

    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->org);
});

it('guarda solo el nombre de la carpeta aunque se pegue la ruta completa', function (?string $entrada, ?string $guardada): void {
    Livewire::test(ListProjects::class)
        ->callAction('create', ['nombre' => 'Tienda online', 'estado' => 'activo', 'carpeta' => $entrada])
        ->assertHasNoActionErrors();

    expect(Project::withoutGlobalScopes()->where('nombre', 'Tienda online')->value('carpeta'))->toBe($guardada);
})->with([
    'nombre' => ['vuln', 'vuln'],
    'ruta linux' => ['/home/usuario/proyectos/vuln/', 'vuln'],
    'ruta windows' => ['C:\\proyectos\\vuln', 'vuln'],
    'con espacios' => ['  fac.ec.docker1  ', 'fac.ec.docker1'],
    'vacía' => ['', null],
    'sin carpeta' => [null, null],
]);

it('permite que varios proyectos compartan carpeta', function (): void {
    foreach (['SIABG', 'SIABG - RRHH'] as $nombre) {
        Project::create(['organization_id' => $this->org->id, 'nombre' => $nombre, 'carpeta' => 'abg', 'estado' => 'activo']);
    }

    expect(Project::withoutGlobalScopes()->where('carpeta', 'abg')->count())->toBe(2);
});
