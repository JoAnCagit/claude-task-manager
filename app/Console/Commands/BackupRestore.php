<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Throwable;

#[AsCommand(name: 'backup:restore', description: 'Restaura una copia sobre la base de datos actual (destructivo)')]
class BackupRestore extends Command
{
    protected $signature = 'backup:restore {file? : Ruta de la copia (por defecto, la más reciente)} {--force : No pedir confirmación}';

    public function handle(DatabaseBackup $backup): int
    {
        $file = $this->argument('file') ?? $backup->latest();

        if (! $file) {
            $this->error('No hay copias de seguridad.');

            return self::FAILURE;
        }

        try {
            $backup->verify($file);
        } catch (Throwable $e) {
            $this->error('La copia no es válida, no se restaura: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Esto REEMPLAZA todos los datos actuales con la copia {$file}. ¿Continuar?")) {
            $this->line('Cancelado.');

            return self::SUCCESS;
        }

        try {
            $backup->restore($file);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Base de datos restaurada. Considera ejecutar: php artisan optimize:clear');

        return self::SUCCESS;
    }
}
