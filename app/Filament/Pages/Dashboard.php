<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\DueTodayTasksWidget;
use App\Filament\Widgets\OverdueTasksWidget;
use App\Filament\Widgets\TaskStatsOverviewWidget;
use App\Filament\Widgets\UpcomingTasksWidget;
use App\Filament\Widgets\WaitingTasksWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static string $routePath = '/';

    protected static ?string $navigationLabel = 'Resumen';

    protected static ?string $title = 'Resumen';

    public function getWidgets(): array
    {
        return [
            TaskStatsOverviewWidget::class,
            OverdueTasksWidget::class,
            DueTodayTasksWidget::class,
            UpcomingTasksWidget::class,
            WaitingTasksWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }

    /** @return array<string> */
    public function getPageClasses(): array
    {
        return ['fi-resumen-page'];
    }
}
