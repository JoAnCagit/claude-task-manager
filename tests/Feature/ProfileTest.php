<?php

use App\Models\Organization;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Livewire\Topbar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->organization = Organization::create(['nombre' => 'Org', 'color' => '#16A34A', 'activa' => true]);
    $this->user = User::factory()->create(['name' => 'ana', 'email' => 'ana@example.com', 'password' => 'Actual1234']);

    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->organization);
});

it('el menú de usuario abre el perfil en una ventana modal con los datos actuales', function (): void {
    Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->assertActionMounted('profile')
        ->assertSchemaStateSet(['name' => 'ana', 'email' => 'ana@example.com']);
});

it('con la contraseña en blanco guarda el nombre y el correo sin pedirla ni cambiarla', function (): void {
    Livewire::test(Topbar::class)
        ->callAction('profile', ['name' => 'anita', 'email' => 'otra@example.com', 'password' => ''])
        ->assertHasNoErrors();

    $user = $this->user->fresh();
    expect($user->name)->toBe('anita')
        ->and($user->email)->toBe('otra@example.com')
        ->and(Hash::check('Actual1234', $user->password))->toBeTrue();
});

it('para cambiar la contraseña pide la contraseña actual correcta', function (array $data): void {
    Livewire::test(Topbar::class)
        ->callAction('profile', $data)
        ->assertHasActionErrors(['currentPassword']);

    $user = $this->user->fresh();
    expect($user->email)->toBe('ana@example.com')
        ->and(Hash::check('Actual1234', $user->password))->toBeTrue();
})->with([
    'sin contraseña actual' => [['email' => 'otra@example.com', 'password' => 'Nueva12345', 'passwordConfirmation' => 'Nueva12345']],
    'con contraseña actual errónea' => [['email' => 'otra@example.com', 'password' => 'Nueva12345', 'passwordConfirmation' => 'Nueva12345', 'currentPassword' => 'mala']],
]);

it('cambia el correo y la contraseña sin cerrar la sesión', function (): void {
    Livewire::test(Topbar::class)
        ->callAction('profile', [
            'email' => 'otra@example.com',
            'password' => 'Nueva12345',
            'passwordConfirmation' => 'Nueva12345',
            'currentPassword' => 'Actual1234',
        ])
        ->assertHasNoErrors();

    $user = $this->user->fresh();
    expect($user->email)->toBe('otra@example.com')
        ->and(Hash::check('Nueva12345', $user->password))->toBeTrue()
        ->and(session('password_hash_'.Filament::getAuthGuard()))->toBe($user->password);
});

it('no deja usar un nombre de usuario que ya tiene otro', function (): void {
    User::factory()->create(['name' => 'luis']);

    Livewire::test(Topbar::class)
        ->callAction('profile', ['name' => 'luis'])
        ->assertHasActionErrors(['name' => 'unique']);

    expect($this->user->fresh()->name)->toBe('ana');
});

it('quien tiene una contraseña provisional no ve el perfil', function (): void {
    $this->user->forceFill(['must_change_password' => true])->save();

    Livewire::test(Topbar::class)->assertActionDoesNotExist('profile');
});

it('el menú de usuario muestra arriba el nombre y el correo', function (): void {
    $this->get(Filament::getUrl($this->organization))
        ->assertOk()
        ->assertSeeInOrder(['fi-user-menu-identity-name">ana<', 'fi-user-menu-identity-email">ana@example.com<', 'Perfil', 'fi-theme-switcher'], false);
});
