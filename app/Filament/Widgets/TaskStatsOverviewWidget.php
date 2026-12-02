<?php

namespace App\Filament\Widgets;

use App\Enums\TaskStatus;
use App\Models\Task;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TaskStatsOverviewWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = ['default' => 2, 'md' => 3, 'xl' => 6];

    protected function getStats(): array
    {
        $organizationId = Filament::getTenant()?->getKey() ?? 0;
        $start = now();
        $end = $start->copy()->addDay()->startOfDay();

        $totals = Task::query()
            ->where('organization_id', $organizationId)
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(case when estado = ? then 1 end) as resueltas', [TaskStatus::Resuelta->value])
            ->selectRaw('count(case when estado = ? then 1 end) as implementadas', [TaskStatus::Implementada->value])
            ->first();

        return [
            Stat::make('Atrasadas', Task::query()
                ->where('organization_id', $organizationId)
                ->overdue()
                ->count())
                ->description('Requieren atención')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color('danger'),
            Stat::make('Vencen hoy', Task::query()
                ->where('organization_id', $organizationId)
                ->dueBetween($start, $end)
                ->count())
                ->description('Para hoy')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),
            Stat::make('Esperando', Task::query()
                ->where('organization_id', $organizationId)
                ->where('estado', TaskStatus::Esperando->value)
                ->count())
                ->description('Pendientes de terceros')
                ->descriptionIcon('heroicon-m-pause-circle')
                ->color('info'),
            Stat::make('Total de tareas', (int) $totals->total)
                ->description('Todas las tareas')
                ->descriptionIcon('heroicon-m-clipboard-document-list')
                ->color('gray'),
            Stat::make('Resueltas', (int) $totals->resueltas)
                ->description('Hechas, sin aplicar en producción')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),
            Stat::make('Implementadas', (int) $totals->implementadas)
                ->description('Aplicadas en producción')
                ->descriptionIcon('heroicon-m-rocket-launch')
                ->color('teal'),
        ];
    }
}
