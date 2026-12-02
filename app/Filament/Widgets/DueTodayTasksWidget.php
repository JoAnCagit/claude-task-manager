<?php

namespace App\Filament\Widgets;

use Illuminate\Database\Eloquent\Builder;

class DueTodayTasksWidget extends TaskDashboardTableWidget
{
    protected function emptyMessage(): string
    {
        return 'Nada vence hoy';
    }

    protected function accentColor(): string
    {
        return 'warning';
    }

    protected function headingIcon(): string
    {
        return 'heroicon-o-clock';
    }

    protected function heading(): string
    {
        return 'Vencen hoy';
    }

    protected function tasksQuery(): Builder
    {
        $start = now();

        return $this->tenantTasks()
            ->dueBetween($start, $start->copy()->addDay()->startOfDay())
            ->orderBy('fecha_limite');
    }
}
