<?php

namespace App\Notifications;

use App\Filament\Resources\Tasks\TaskResource;

class TaskOverdueNotification extends TaskNotification
{
    protected function subject(): string
    {
        $count = $this->sections['vencidas']->count();

        return ($count === 1 ? '1 tarea vencida' : "{$count} tareas vencidas")." · {$this->organization->nombre}";
    }

    protected function sectionTitles(): array
    {
        return ['vencidas' => 'Pasaron a vencidas'];
    }

    protected function tasksUrl(): string
    {
        return TaskResource::getUrl(
            'index',
            ['filters' => ['vencidas' => ['isActive' => true]]],
            isAbsolute: false,
            panel: 'admin',
            tenant: $this->organization,
        );
    }
}
