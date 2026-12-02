<?php

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('el seeder crea el administrador y las organizaciones, sin proyectos ni tareas, y es repetible', function () {
    config([
        'auth.admin.email' => 'admin@example.test',
        'auth.admin.password' => 'UnaClaveDePrueba!234',
    ]);

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(1)
        ->and(User::where('email', 'admin@example.test')->exists())->toBeTrue()
        ->and(Organization::count())->toBe(3)
        ->and(Organization::where('activa', true)->count())->toBe(3)
        ->and(Project::count())->toBe(0)
        ->and(Task::count())->toBe(0);
});
