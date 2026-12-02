<?php

namespace App\Console\Commands;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;

#[AsCommand(name: 'tasks:resolve', description: 'Marca una tarea como resuelta y guarda la causa del problema y la solución')]
class ResolveTask extends Command
{
    protected $signature = 'tasks:resolve
        {tarea : Id de la tarea}
        {solucion : Qué se hizo, en pocas palabras}
        {--causa= : Qué provocaba el problema (si la tarea era un problema)}';

    public function handle(): int
    {
        $task = Task::query()->with('project')->find($this->argument('tarea'));

        if (! $task) {
            $this->error("No existe la tarea #{$this->argument('tarea')}.");

            return self::FAILURE;
        }

        if ($task->estado?->isClosed()) {
            $this->error("La tarea #{$task->id} ya está «{$task->estado->label()}».");

            return self::FAILURE;
        }

        $solucion = trim((string) $this->argument('solucion'));
        $causa = trim((string) $this->option('causa'));

        if ($solucion === '') {
            $this->error('La solución no puede estar vacía.');

            return self::FAILURE;
        }

        // La descripción no se toca: la causa y la solución tienen sus propios campos.
        $task->causa = $causa === '' ? null : $causa;
        $task->solucion = $solucion;
        // `resuelta_en` y los campos de «esperando» los ajusta TaskObserver.
        $task->estado = TaskStatus::Resuelta;
        $task->save();

        $this->info("Tarea #{$task->id} «{$task->titulo}» ({$task->project?->nombre}) marcada como resuelta.");

        return self::SUCCESS;
    }
}
