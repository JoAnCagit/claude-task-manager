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

it('cambia el nombre sin pedir la contraseña actual', function (): void {
    Livewire::test(Topbar::class)
        ->callAction('profile', ['name' => 'anita'])
        ->assertHasNoErrors();

    expect($this->user->fresh()->name)->toBe('anita');
});

it('para cambiar el correo o la contraseña pide la contraseña actual correcta', function (array $data): void {
    Livewire::test(Topbar::class)
        ->callAction('profile', $data)
        ->assertHasActionErrors(['currentPassword']);

    $user = $this->user->fresh();
    expect($user->email)->toBe('ana@example.com')
        ->and(Hash::check('Actual1234', $user->password))->toBeTrue();
})->with([
    'correo sin contraseña actual' => [['email' => 'otra@example.com']],
    'correo con contraseña actual errónea' => [['email' => 'otra@example.com', 'currentPassword' => 'mala']],
    'contraseña sin contraseña actual' => [['password' => 'Nueva12345', 'passwordConfirmation' => 'Nueva12345']],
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
