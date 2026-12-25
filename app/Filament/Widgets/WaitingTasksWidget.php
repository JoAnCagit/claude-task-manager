<?php

namespace App\Filament\Widgets;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\LocalDateTimeFormatter;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class WaitingTasksWidget extends TaskDashboardTableWidget
{
    protected function emptyMessage(): string
    {
        return 'No estás esperando nada';
    }

    protected function accentColor(): string
    {
        return 'info';
    }

    protected function headingIcon(): string
    {
        return 'heroicon-o-pause-circle';
    }

    protected function heading(): string
    {
        return 'Esperando (de alguien o de algo)';
    }

    protected function taskColumns(): array
    {
        $columns = array_values(array_filter(
            parent::taskColumns(),
            fn (TextColumn $column): bool => $column->getName() !== 'estado',
        ));
        array_splice($columns, 2, 0, [
            TextColumn::make('esperando_a')
                ->label('Esperando a')
                ->placeholder('—')
                ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(nl2br(e(trim($state)))))
                // Texto largo: se parte en varias líneas en vez de ensanchar la columna; las listas, una cosa por línea.
                ->wrap()
                ->extraAttributes(['style' => 'min-width: 10rem; max-width: 16rem; overflow-wrap: anywhere;']),
        ]);

        return [
            ...$columns,
            TextColumn::make('esperando_desde')
                ->label('Desde')
                ->extraAttributes(['style' => 'min-width: 6.5rem;'])
                ->state(fn (Task $record): string => app(LocalDateTimeFormatter::class)->format($record->esperando_desde)),
            TextColumn::make('dias_esperando')
                ->label('Días')
                ->state(fn (Task $record): int => $record->waitingDays())
                ->badge()
                ->color(fn (int $state): string => $state >= max(1, (int) config('tasks.waiting_alert_after_days', 3)) ? 'danger' : 'gray'),
        ];
    }

    protected function tasksQuery(): Builder
    {
        return $this->tenantTasks()
            ->where('estado', TaskStatus::Esperando->value)
            ->orderBy('esperando_desde');
    }
}
