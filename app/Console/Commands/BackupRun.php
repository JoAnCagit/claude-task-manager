<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Throwable;

#[AsCommand(name: 'backup:run', description: 'Crea una copia comprimida de la base de datos y borra las antiguas')]
class BackupRun extends Command
{
    protected $signature = 'backup:run';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $file = $backup->create();
            $backup->verify($file);
        } catch (Throwable $e) {
            $this->error('La copia falló: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $size = round(filesize($file) / 1024, 1);
        $removed = $backup->prune();
        $this->info("Copia creada y verificada: {$file} ({$size} KB). Copias antiguas borradas: {$removed}.");

        return self::SUCCESS;
    }
}
