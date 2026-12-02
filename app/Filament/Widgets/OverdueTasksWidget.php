<?php

namespace App\Filament\Widgets;

use Illuminate\Database\Eloquent\Builder;

class OverdueTasksWidget extends TaskDashboardTableWidget
{
    protected function emptyMessage(): string
    {
        return 'Sin tareas atrasadas 🎉';
    }

    protected function accentColor(): string
    {
        return 'danger';
    }

    protected function headingIcon(): string
    {
        return 'heroicon-o-exclamation-triangle';
    }

    protected function heading(): string
    {
        return 'Atrasadas';
    }

    protected function tasksQuery(): Builder
    {
        return $this->tenantTasks()
            ->overdue()
            ->orderBy('fecha_limite');
    }
}
