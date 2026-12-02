<?php

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('el seeder crea el administrador y las organizaciones, sin proyectos ni tareas, y es repetible', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admin = User::sole();

    expect($admin->name)->toBe('admin')
        ->and($admin->email)->toBe('admin@example.com')
        ->and(Hash::check('Cambiar123', $admin->password))->toBeTrue()
        ->and($admin->must_change_password)->toBeTrue()
        ->and(Organization::count())->toBe(3)
        ->and(Organization::where('activa', true)->count())->toBe(3)
        ->and(Project::count())->toBe(0)
        ->and(Task::count())->toBe(0);
});

test('repetir el seeder no restablece la contraseña ni crea otro administrador si ya hay usuarios', function () {
    $user = User::factory()->create(['password' => 'MiClaveBuena1']);

    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(1)
        ->and(Hash::check('MiClaveBuena1', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->must_change_password)->toBeFalse();
});
