<?php

namespace App\Notifications;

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
}
