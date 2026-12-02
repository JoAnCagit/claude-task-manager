<?php

use App\Filament\Pages\Auth\ChangePassword;
use App\Models\Organization;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $this->organization = Organization::create(['nombre' => 'Org', 'color' => '#16A34A', 'activa' => true]);
    $this->user = User::factory()->create(['password' => 'Cambiar123', 'must_change_password' => true]);
});

it('no deja entrar al panel hasta cambiar la contraseña', function (): void {
    $this->actingAs($this->user);

    $this->get('/admin')->assertRedirect(route('filament.admin.password.change'));
    $this->get("/admin/organizacion/{$this->organization->id}/tasks")->assertRedirect(route('filament.admin.password.change'));
    $this->get(route('filament.admin.password.change'))->assertOk()->assertSee('Cambia tu contraseña');
});

it('al cambiarla deja continuar', function (): void {
    $this->actingAs($this->user);

    Livewire::test(ChangePassword::class)
        ->fillForm(['password' => 'OtraClave456', 'passwordConfirmation' => 'OtraClave456'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $user = $this->user->fresh();
    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('OtraClave456', $user->password))->toBeTrue();

    $this->get("/admin/organizacion/{$this->organization->id}/tasks")->assertOk();
});

it('exige una contraseña nueva, distinta de la provisional y confirmada', function (array $data, ?string $message): void {
    $this->actingAs($this->user);

    $test = Livewire::test(ChangePassword::class)
        ->fillForm($data)
        ->call('save')
        ->assertHasFormErrors(['password']);

    if ($message) {
        $test->assertSee($message);
    }

    expect($this->user->fresh()->must_change_password)->toBeTrue();
})->with([
    'la misma' => [['password' => 'Cambiar123', 'passwordConfirmation' => 'Cambiar123'], 'tiene que ser distinta de la actual'],
    'corta' => [['password' => 'abc', 'passwordConfirmation' => 'abc'], null],
    'sin confirmar' => [['password' => 'OtraClave456', 'passwordConfirmation' => 'Otra'], null],
]);

it('quien no tiene que cambiarla no ve la página', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get("/admin/organizacion/{$this->organization->id}/tasks")->assertOk();
    Livewire::test(ChangePassword::class)->assertRedirect();
});

it('permite cerrar sesión sin cambiarla', function (): void {
    $this->actingAs($this->user);

    Livewire::test(ChangePassword::class)->call('logout')->assertRedirect(Filament::getLoginUrl());

    expect(auth()->check())->toBeFalse();
});
