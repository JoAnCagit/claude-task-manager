<?php

namespace App\Console\Commands;

use App\Models\Task;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;

#[AsCommand(name: 'tasks:cancel', description: 'Marca una tarea como cancelada y guarda el motivo; no la borra')]
class CancelTask extends Command
{
    protected $signature = 'tasks:cancel
        {tarea : Código de la tarea (p. ej. GES-12) o su id}
        {motivo : Por qué no se va a hacer (duplicada, fusionada con otra, descartada…)}';

    public function handle(): int
    {
        $task = Task::findByReference((string) $this->argument('tarea'));

        if (! $task) {
            $this->error("No existe la tarea {$this->argument('tarea')}.");

            return self::FAILURE;
        }

        $motivo = trim((string) $this->argument('motivo'));

        if ($motivo === '') {
            $this->error('El motivo no puede estar vacío.');

            return self::FAILURE;
        }

        if (! $task->cancel($motivo)) {
            $this->error("La tarea {$task->codigo} ya está «{$task->estado->label()}».");

            return self::FAILURE;
        }

        $this->info("Tarea {$task->codigo} «{$task->titulo}» ({$task->project?->nombre}) marcada como cancelada.");

        return self::SUCCESS;
    }
}
