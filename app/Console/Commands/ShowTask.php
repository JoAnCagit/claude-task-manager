<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesApiJson;
use App\Http\Resources\V1\TaskResource;
use App\Models\Task;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'tasks:show', description: 'Muestra en JSON el detalle de una tarea y las rutas de sus capturas')]
class ShowTask extends Command
{
    use WritesApiJson;

    protected $signature = 'tasks:show {tarea : Código de la tarea (p. ej. GES-12) o su id}';

    public function handle(): int
    {
        $task = Task::findByReference((string) $this->argument('tarea'), Task::query()->accessible());

        if (! $task) {
            $this->error("No existe la tarea {$this->argument('tarea')}.");

            return self::FAILURE;
        }

        $this->writeJson(new TaskResource($task->load('project', 'organization')));

        foreach ($task->imagenes ?? [] as $image) {
            $path = str_replace('\\', '/', Storage::disk('public')->path($image));
            $this->output->writeln("captura: {$path}", OutputInterface::OUTPUT_RAW);
        }

        return self::SUCCESS;
    }
}
