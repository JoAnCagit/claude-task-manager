<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Throwable;

#[AsCommand(name: 'backup:restore', description: 'Restaura una copia sobre la base de datos actual (antes guarda una copia del estado actual)')]
class BackupRestore extends Command
{
    public const SAFETY_SUFFIX = DatabaseBackup::SUFFIX_SAFETY;

    protected $signature = 'backup:restore
        {file? : Ruta de la copia (por defecto, la más reciente)}
        {--force : No pedir confirmación}
        {--sin-copia : No guardar antes una copia del estado actual (p. ej., si la base está dañada)}';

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

        if (! $this->option('sin-copia') && ! $this->saveCurrentState($backup)) {
            return self::FAILURE;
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

    /** Copia del estado actual, para poder deshacer la restauración. Devuelve false si hay que abortar. */
    private function saveCurrentState(DatabaseBackup $backup): bool
    {
        try {
            $safety = $backup->create(self::SAFETY_SUFFIX);
            $backup->verify($safety);
        } catch (Throwable $e) {
            $this->error('No se pudo guardar una copia del estado actual: '.$e->getMessage());

            if ($this->option('force') || ! $this->confirm('¿Restaurar igualmente, sin esa copia?')) {
                $this->line('No se ha restaurado nada. Si la base actual está dañada, repite con --sin-copia.');

                return false;
            }

            return true;
        }

        $this->line("Copia del estado actual: {$safety}");
        $this->line("Para deshacer la restauración: php artisan backup:restore {$safety}");

        return true;
    }
}
