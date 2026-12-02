<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Credenciales iniciales: la contraseña es provisional y se obliga a cambiarla al entrar. */
    public const ADMIN_NAME = 'admin';

    public const ADMIN_EMAIL = 'admin@example.com';

    public const ADMIN_PASSWORD = 'Cambiar123';

    public function run(): void
    {
        // Solo en una instalación vacía: repetir el seeder nunca restablece la contraseña provisional.
        if (User::query()->doesntExist()) {
            User::create([
                'name' => self::ADMIN_NAME,
                'email' => self::ADMIN_EMAIL,
                'password' => self::ADMIN_PASSWORD,
                'must_change_password' => true,
            ]);
        }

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
