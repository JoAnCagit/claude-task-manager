<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $adminEmail = config('auth.admin.email');
        $adminPassword = config('auth.admin.password');

        if (! filled($adminEmail) || ! filled($adminPassword)) {
            throw new RuntimeException('Configura ADMIN_EMAIL y ADMIN_PASSWORD en el archivo .env antes de ejecutar los seeders.');
        }

        User::updateOrCreate(
            ['email' => $adminEmail],
            ['name' => 'Admin', 'password' => $adminPassword],
        );

        $organizations = collect([
            [
                'nombre' => 'Mi empresa',
                'color' => '#2563EB',
            ],
            [
                'nombre' => 'Proyectos propios',
                'color' => '#059669',
            ],
            [
                'nombre' => 'Clientes',
                'color' => '#D97706',
            ],
        ]);

        foreach ($organizations as $data) {
            Organization::updateOrCreate(
                ['nombre' => $data['nombre']],
                [
                    'color' => $data['color'],
                    'activa' => true,
                ],
            );
        }
    }
}
