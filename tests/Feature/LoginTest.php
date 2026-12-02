<?php

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Profile;
use App\Models\Organization;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => Filament::setCurrentPanel('admin'));

it('permite iniciar sesión con el correo', function (): void {
    $user = User::factory()->create(['password' => 'secreto123']);

    Livewire::test(Login::class)
        ->fillForm(['login' => $user->email, 'password' => 'secreto123'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(auth()->id())->toBe($user->id);
});

it('permite iniciar sesión con el nombre de usuario', function (): void {
    $user = User::factory()->create(['name' => 'jose.perez', 'password' => 'secreto123']);

    Livewire::test(Login::class)
        ->fillForm(['login' => 'jose.perez', 'password' => 'secreto123'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(auth()->id())->toBe($user->id);
});

it('rechaza una contraseña incorrecta', function (): void {
    User::factory()->create(['name' => 'jose.perez', 'password' => 'secreto123']);

    Livewire::test(Login::class)
        ->fillForm(['login' => 'jose.perez', 'password' => 'mala'])
        ->call('authenticate')
        ->assertHasFormErrors(['login']);

    expect(auth()->check())->toBeFalse();
});

it('el perfil muestra la barra superior y el menú', function (): void {
    $user = User::factory()->create();
    $organization = Organization::create(['nombre' => 'Org', 'color' => '#16A34A', 'activa' => true]);

    $this->actingAs($user)->get(Profile::getUrl(['tenant' => $organization]))
        ->assertOk()
        ->assertSee('fi-topbar', false)
        ->assertSee('fi-sidebar', false);
});
