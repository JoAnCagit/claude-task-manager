<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Throwable;

#[AsCommand(name: 'backup:verify', description: 'Verifica una copia; con --full la restaura en una base temporal y cuenta registros')]
class BackupVerify extends Command
{
    protected $signature = 'backup:verify {file? : Ruta de la copia (por defecto, la más reciente)} {--full : Prueba de restauración completa en una base temporal}';

    public function handle(DatabaseBackup $backup): int
    {
        $file = $this->argument('file') ?? $backup->latest();

        if (! $file) {
            $this->error('No hay copias de seguridad.');

            return self::FAILURE;
        }

        try {
            if ($this->option('full')) {
                $counts = $backup->restoreTest($file);
                $this->info("Restauración de prueba correcta: {$file}");
                $this->table(['Tabla', 'Registros'], collect($counts)->map(fn ($n, $t) => [$t, $n])->values()->all());
            } else {
                $backup->verify($file);
                $this->info("Copia válida: {$file}");
            }
        } catch (Throwable $e) {
            $this->error('Verificación fallida: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
