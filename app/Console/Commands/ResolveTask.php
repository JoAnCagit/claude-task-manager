<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Models\User;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;

#[AsCommand(name: 'tasks:resolve', description: 'Marca una tarea como resuelta y guarda la causa del problema y la solución')]
class ResolveTask extends Command
{
    protected $signature = 'tasks:resolve
        {tarea : Código de la tarea (p. ej. GES-12) o su id}
        {solucion : Qué se hizo, en pocas palabras}
        {--causa= : Qué provocaba el problema (si la tarea era un problema)}';

    public function handle(): int
    {
        $task = Task::findByReference((string) $this->argument('tarea'));

        if (! $task) {
            $this->error("No existe la tarea {$this->argument('tarea')}.");

            return self::FAILURE;
        }

        $solucion = trim((string) $this->argument('solucion'));

        if ($solucion === '') {
            $this->error('La solución no puede estar vacía.');

            return self::FAILURE;
        }

        // En la terminal no hay sesión: solo se sabe quién la resuelve si la instalación es de una única persona.
        $users = User::query()->limit(2)->get();

        if (! $task->resolve($solucion, $this->option('causa'), $users->count() === 1 ? $users->first() : null)) {
            $this->error("La tarea {$task->codigo} ya está «{$task->estado->label()}».");

            return self::FAILURE;
        }

        $this->info("Tarea {$task->codigo} «{$task->titulo}» ({$task->project?->nombre}) marcada como resuelta.");

        return self::SUCCESS;
    }
}
