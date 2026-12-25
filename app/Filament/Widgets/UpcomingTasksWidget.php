<?php

namespace App\Filament\Widgets;

use Illuminate\Database\Eloquent\Builder;

class UpcomingTasksWidget extends TaskDashboardTableWidget
{
    protected function emptyMessage(): string
    {
        return 'Nada en los próximos 7 días';
    }

    protected function accentColor(): string
    {
        return 'amber';
    }

    protected function headingIcon(): string
    {
        return 'heroicon-o-calendar-days';
    }

    protected function heading(): string
    {
        return 'Próximos 7 días';
    }

    protected function tasksQuery(): Builder
    {
        $start = now()->addDay()->startOfDay();

        return $this->tenantTasks()
            ->dueBetween($start, $start->copy()->addDays(7))
            ->orderBy('fecha_limite');
    }
}
