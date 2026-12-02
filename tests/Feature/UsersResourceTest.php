<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Organization;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->organization = Organization::create(['nombre' => 'Org', 'color' => '#16A34A', 'activa' => true]);
    $this->user = User::factory()->create(['name' => 'ana', 'email' => 'ana@example.com']);
    $this->other = User::factory()->create(['name' => 'luis', 'email' => 'luis@example.com']);

    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->organization);
});

it('cualquier usuario ve la lista de todos los usuarios', function (): void {
    $this->get("/admin/organizacion/{$this->organization->id}/users")
        ->assertOk()->assertSee('ana@example.com')->assertSee('luis@example.com');
});

it('crea un usuario con contraseña provisional que tendrá que cambiar al entrar', function (): void {
    Livewire::test(ListUsers::class)
        ->callAction('create', ['name' => 'eva', 'email' => 'eva@example.com', 'password' => 'Provisional1'])
        ->assertHasNoActionErrors();

    $eva = User::where('email', 'eva@example.com')->firstOrFail();

    expect($eva->name)->toBe('eva')
        ->and($eva->must_change_password)->toBeTrue()
        ->and(Hash::check('Provisional1', $eva->password))->toBeTrue();
});

it('no crea usuarios con nombre o correo repetidos ni contraseña corta', function (array $data, array $errors): void {
    Livewire::test(ListUsers::class)
        ->callAction('create', [...['name' => 'eva', 'email' => 'eva@example.com', 'password' => 'Provisional1'], ...$data])
        ->assertHasActionErrors($errors);

    expect(User::count())->toBe(2);
})->with([
    'nombre repetido' => [['name' => 'luis'], ['name' => 'unique']],
    'correo repetido' => [['email' => 'luis@example.com'], ['email' => 'unique']],
    'contraseña corta' => [['password' => 'abc'], ['password']],
]);

it('edita el nombre y el correo sin tocar la contraseña', function (): void {
    $hash = $this->other->password;

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('edit')->table($this->other), ['name' => 'luisa', 'email' => 'luisa@example.com'])
        ->assertHasNoActionErrors();

    $other = $this->other->fresh();
    expect($other->name)->toBe('luisa')
        ->and($other->email)->toBe('luisa@example.com')
        ->and($other->password)->toBe($hash);
});

it('restablece la contraseña de otro usuario y le obliga a cambiarla', function (): void {
    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('resetPassword')->table($this->other), ['password' => 'Provisional2'])
        ->assertHasNoActionErrors();

    $other = $this->other->fresh();
    expect($other->must_change_password)->toBeTrue()
        ->and(Hash::check('Provisional2', $other->password))->toBeTrue();
});

it('elimina a otro usuario junto con sus notificaciones', function (): void {
    Notification::make()->title('Aviso')->sendToDatabase($this->other, isEventDispatched: false);
    expect($this->other->notifications()->count())->toBe(1);

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('delete')->table($this->other));

    expect(User::find($this->other->id))->toBeNull()
        ->and(DB::table('notifications')->where('notifiable_id', $this->other->id)->count())->toBe(0);
});

it('no permite eliminarse ni restablecerse la contraseña a uno mismo', function (): void {
    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('delete')->table($this->user))
        ->assertActionHidden(TestAction::make('resetPassword')->table($this->user))
        ->assertActionVisible(TestAction::make('delete')->table($this->other));
});

it('la base de datos no admite dos usuarios con el mismo nombre', function (): void {
    expect(fn () => User::factory()->create(['name' => 'luis']))->toThrow(UniqueConstraintViolationException::class);
});
