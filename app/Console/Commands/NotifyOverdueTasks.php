<?php

namespace App\Console\Commands;

use App\Casts\UtcDateTime;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskOverdueNotification;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;

#[AsCommand(name: 'tasks:notify-overdue', description: 'Avisa de las tareas que acaban de pasar a vencidas, un aviso por organización')]
class NotifyOverdueTasks extends Command
{
    protected $signature = 'tasks:notify-overdue';

    public function handle(): int
    {
        // Los usuarios son globales: todos atienden todas las organizaciones.
        $users = User::all();

        foreach (Organization::query()->where('activa', true)->get() as $organization) {
            $tasks = Task::query()
                ->where('organization_id', $organization->getKey())
                ->overdue()
                ->whereNull('vencida_avisada_en')
                ->with('project')
                ->orderBy('fecha_limite')
                ->get();

            if ($tasks->isEmpty()) {
                continue;
            }

            $users->each(fn (User $user) => $user->notify(
                new TaskOverdueNotification($organization, ['vencidas' => $tasks]),
            ));

            Task::query()->whereKey($tasks->modelKeys())
                ->update(['vencida_avisada_en' => UtcDateTime::toStorage(now())]);

            $this->info("{$organization->nombre}: {$tasks->count()} tarea(s) vencida(s) avisadas.");
        }

        return self::SUCCESS;
    }
}
