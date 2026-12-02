<?php

namespace App\Filament\Widgets;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\LocalDateTimeFormatter;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Enums\IconSize;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

use function Filament\Support\generate_icon_html;

abstract class TaskDashboardTableWidget extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected function emptyMessage(): string
    {
        return 'Nada por aquí';
    }

    protected function emptyIcon(): string
    {
        return 'heroicon-o-check-circle';
    }

    abstract protected function heading(): string;

    /** Color del panel (danger, warning, info, gray...): marca la franja superior y el icono. */
    protected function accentColor(): string
    {
        return 'gray';
    }

    protected function headingIcon(): string
    {
        return 'heroicon-o-queue-list';
    }

    /** Título con icono y contador, para que cada tabla se distinga de un vistazo. */
    protected function headingHtml(): Htmlable
    {
        $icon = generate_icon_html($this->headingIcon(), size: IconSize::Medium)?->toHtml() ?? '';
        $count = $this->tasksQuery()->count();

        return new HtmlString(
            '<span class="fi-dash-heading">'
            .'<span class="fi-dash-heading-icon">'.$icon.'</span>'
            .'<span>'.e($this->heading()).'</span>'
            .'<span class="fi-dash-heading-count">'.$count.'</span>'
            .'</span>'
        );
    }

    abstract protected function tasksQuery(): Builder;

    protected function taskColumns(): array
    {
        return [
            TextColumn::make('titulo')
                ->label('Tarea')
                ->weight('medium')
                // La tarea ocupa el espacio sobrante; el resto de columnas tiene un ancho
                // mínimo para que se alineen igual en todas las tablas del Resumen.
                ->grow()
                ->wrap(),
            TextColumn::make('project.nombre')
                ->label('Proyecto')
                ->icon('heroicon-o-folder')
                ->color('gray')
                ->extraAttributes(['style' => 'min-width: 9rem;'])
                ->wrap(),
            TextColumn::make('estado')
                ->label('Estado')
                ->extraAttributes(['style' => 'min-width: 6.5rem;'])
                ->badge()
                ->formatStateUsing(fn (?TaskStatus $state): ?string => $state?->label())
                ->color(fn (?TaskStatus $state): string => $state?->color() ?? 'gray'),
            TextColumn::make('prioridad')
                ->label('Prioridad')
                ->extraAttributes(['style' => 'min-width: 5.5rem;'])
                ->badge()
                ->formatStateUsing(fn (?TaskPriority $state): ?string => $state?->label())
                ->color(fn (?TaskPriority $state): string => $state?->color() ?? 'gray'),
            TextColumn::make('fecha_limite')
                ->label('Fecha límite')
                ->extraAttributes(['style' => 'min-width: 8.5rem;'])
                ->state(fn (Task $record): string => app(LocalDateTimeFormatter::class)
                    ->format($record->fecha_limite))
                ->description(fn (Task $record): ?string => $record->fecha_limite
                    ? $record->fecha_limite->copy()->locale('es')->diffForHumans()
                    : null)
                ->color(fn (Task $record): string => $record->isOverdue() ? 'danger' : 'gray')
                ->sortable(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->tasksQuery())
            ->heading(fn (): Htmlable => $this->headingHtml())
            ->extraAttributes([
                'class' => 'fi-dash-table',
                'style' => sprintf(
                    '--dash-400: var(--%1$s-400); --dash-500: var(--%1$s-500); --dash-600: var(--%1$s-600);',
                    $this->accentColor(),
                ),
            ])
            ->emptyStateHeading($this->emptyMessage())
            ->emptyStateIcon($this->emptyIcon())
            ->columns($this->taskColumns())
            ->recordActions([
                Action::make('resolver')
                    ->label('Resolver')
                    ->icon('heroicon-o-check-circle')
                    ->iconButton()
                    ->color('success')
                    ->authorize('update')
                    ->visible(fn (Task $record): bool => ! $record->estado->isClosed())
                    ->action(fn (Task $record) => $record->update(['estado' => TaskStatus::Resuelta])),
                Action::make('posponer')
                    ->label('Posponer un día')
                    ->icon('heroicon-o-clock')
                    ->iconButton()
                    ->authorize('update')
                    ->visible(fn (Task $record): bool => ! $record->estado->isClosed())
                    ->action(fn (Task $record) => $record->update([
                        'fecha_limite' => ($record->fecha_limite ?? now())->copy()->addDay(),
                    ])),
            ])
            ->recordActionsColumnLabel('Acciones')
            ->recordAction(null)
            ->recordUrl(null)
            ->defaultSort('fecha_limite')
            ->stackedOnMobile()
            // Con 5 tareas o menos sobra el pie de paginación.
            ->paginated(fn (): bool => $this->tasksQuery()->count() > 5)
            ->paginationPageOptions([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }

    protected function tenantTasks(): Builder
    {
        return Task::query()
            ->where('organization_id', Filament::getTenant()?->getKey() ?? 0)
            ->with(['project', 'organization']);
    }
}
