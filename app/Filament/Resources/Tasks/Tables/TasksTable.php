<?php

namespace App\Filament\Resources\Tasks\Tables;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Resources\Tasks\Schemas\TaskInfolist;
use App\Models\Project;
use App\Models\Task;
use App\Services\LocalDateTimeFormatter;
use App\Services\TaskExport;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TasksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query, $livewire): Builder => $query->when(
                filled($livewire->projectId ?? null),
                fn (Builder $query): Builder => $query->where('project_id', $livewire->projectId),
            ))
            ->columns([
                TextColumn::make('project.nombre')
                    ->label('Proyecto')
                    ->searchable()
                    ->sortable()
                    ->hidden(fn ($livewire): bool => filled($livewire->projectId ?? null)),
                TextColumn::make('codigo')
                    ->label('Código')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('project', fn (Builder $project) => $project->where('codigo', 'like', '%'.addcslashes(trim($search), '%_\\').'%'))
                        ->orWhere(fn (Builder $number) => $number->when(
                            preg_match('/(\d+)$/', trim($search), $matches),
                            fn (Builder $number) => $number->where('numero', (int) $matches[1]),
                            fn (Builder $number) => $number->whereRaw('1 = 0'),
                        )))
                    ->sortable(['numero'])
                    ->copyable()
                    ->color('gray'),
                TextColumn::make('titulo')
                    ->label('Tarea')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                ImageColumn::make('imagenes')
                    ->label('Capturas')
                    ->disk('public')
                    ->imageSize(40)
                    ->stacked()
                    ->limit(3)
                    ->limitedRemainingText()
                    ->square()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->action(
                        Action::make('verImagenes')
                            ->modalHeading(fn (Task $record): string => "{$record->codigo} · {$record->titulo}")
                            ->modalContent(fn (Task $record) => view('filament.tasks.imagenes-modal', ['record' => $record]))
                            ->modalWidth('4xl')
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Cerrar')
                    ),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (?TaskType $state): ?string => $state?->label())
                    ->color(fn (?TaskType $state): string => $state?->color() ?? 'gray')
                    ->icon(fn (?TaskType $state): ?string => $state?->icon())
                    ->placeholder('Sin tipo')
                    ->sortable(),
                SelectColumn::make('estado')
                    ->label('Estado')
                    // «Esperando» exige indicar a quién; eso solo se puede hacer desde el formulario de edición.
                    ->options(fn (Task $record): array => Arr::except(
                        TaskStatus::options(),
                        blank($record->esperando_a) ? [TaskStatus::Esperando->value] : [],
                    ))
                    ->selectablePlaceholder(false)
                    ->disabled(fn (Task $record): bool => $record->trashed() || ! auth()->user()?->can('update', $record))
                    ->sortable(),
                TextColumn::make('prioridad')
                    ->label('Prioridad')
                    ->badge()
                    ->formatStateUsing(fn (?TaskPriority $state): ?string => $state?->label())
                    ->color(fn (?TaskPriority $state): string => $state?->color() ?? 'gray')
                    ->sortable(),
                TextColumn::make('esperando_a')
                    ->label('Esperando a')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    // En una línea y cortado con «...»; el texto completo (con sus saltos de línea) sale al pasar el ratón.
                    ->state(fn (Task $record): ?string => $record->waitingForSummary())
                    ->limit(22)
                    ->tooltip(fn (Task $record): ?string => mb_strlen((string) $record->waitingForSummary()) > 22
                        ? $record->esperando_a
                        : null),
                TextColumn::make('resuelta_por')
                    ->label('Resuelta por')
                    ->state(fn (Task $record): ?string => $record->resolverName())
                    ->placeholder('—')
                    // El nombre puede venir del usuario o, si no es de esta instalación, de la propia tarea.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('resolvedBy', fn (Builder $user) => $user->whereLike('name', '%'.addcslashes($search, '%_\\').'%'))
                        ->orWhereLike('resuelta_por_nombre', '%'.addcslashes($search, '%_\\').'%'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        'coalesce((select name from users where users.id = tasks.resuelta_por), resuelta_por_nombre) '.($direction === 'desc' ? 'desc' : 'asc'),
                    ))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('fecha_inicio')
                    ->label('Antigüedad')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Task $record): string => static::ageLabel($record))
                    ->tooltip(fn (Task $record): string => static::ageTooltip($record))
                    // Ordenar por antigüedad es lo inverso de ordenar por fecha de inicio.
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy('fecha_inicio', $direction === 'asc' ? 'desc' : 'asc')),
                TextColumn::make('fecha_limite')
                    ->label('Fecha límite')
                    ->state(fn (Task $record): string => app(LocalDateTimeFormatter::class)
                        ->format($record->fecha_limite, withWeekday: false))
                    ->placeholder('Sin fecha')
                    ->width('7rem')
                    ->color(fn (Task $record): string => $record->isOverdue() ? 'danger' : 'gray')
                    ->sortable(),
            ])
            ->defaultSort('fecha_limite')
            ->filters([
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(TaskStatus::options()),
                SelectFilter::make('prioridad')
                    ->label('Prioridad')
                    ->options(TaskPriority::options()),
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(TaskType::options()),
                Filter::make('vencidas')
                    ->label('Vencidas')
                    ->query(fn (Builder $query): Builder => $query->overdue()),
                Filter::make('esperando_mucho')
                    ->label('Esperando demasiado')
                    ->query(fn (Builder $query): Builder => $query->waitingTooLong()),
                TrashedFilter::make()
                    ->label('Eliminados')
                    ->trueLabel('Incluir eliminados')
                    ->falseLabel('Solo eliminados')
                    ->placeholder('Sin eliminados'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver detalles')
                    ->modalHeading(fn (Task $record): string => "{$record->codigo} · {$record->titulo}")
                    ->modalWidth(Width::ThreeExtraLarge)
                    ->schema(TaskInfolist::components())
                    ->iconButton(),
                Action::make('resolver')
                    ->label('Resolver')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->color('success')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn (Task $record): bool => ! $record->estado->isClosed())
                    ->action(fn (Task $record) => $record->update(['estado' => TaskStatus::Resuelta])),
                Action::make('implementar')
                    ->label('Marcar como implementada')
                    ->modalDescription('Confirma que ya está aplicada en producción.')
                    ->icon(Heroicon::OutlinedRocketLaunch)
                    ->iconButton()
                    ->color('teal')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn (Task $record): bool => $record->estado === TaskStatus::Resuelta)
                    ->action(fn (Task $record) => $record->update(['estado' => TaskStatus::Implementada])),
                Action::make('cancelar')
                    ->label('Cancelar tarea')
                    ->modalDescription('La tarea se cierra sin hacerse; no se borra y puedes volver a abrirla cambiando su estado.')
                    ->modalSubmitActionLabel('Cancelar tarea')
                    ->modalCancelActionLabel('Volver')
                    ->modalWidth(Width::Large)
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->iconButton()
                    ->color('gray')
                    ->authorize('update')
                    ->visible(fn (Task $record): bool => ! $record->estado->isClosed())
                    ->schema([
                        Textarea::make('motivo')
                            ->label('Motivo')
                            ->helperText('Por ejemplo: «Fusionada con GES-12» o «El cliente ya no la necesita».')
                            ->rows(2)
                            ->autosize()
                            ->required()
                            ->autofocus(),
                    ])
                    ->action(fn (Task $record, array $data) => $record->cancel($data['motivo'])),
                EditAction::make()->label('Editar')->modalHeading(fn (Task $record): string => "Editar tarea {$record->codigo}")->iconButton(),
                DeleteAction::make()->label('Borrar')->iconButton(),
                RestoreAction::make()->label('Restaurar')->iconButton(),
                ForceDeleteAction::make()->label('Eliminar definitivamente')->iconButton(),
            ])
            ->recordActionsColumnLabel('Acciones')
            ->recordAction(null)
            ->recordUrl(null)
            // En la barra de la tabla, junto al selector de proyecto, la búsqueda y los filtros.
            ->toolbarActions([
                ActionGroup::make([
                    static::exportAction(TaskExport::Xlsx, 'Excel'),
                    static::exportAction(TaskExport::Pdf, 'PDF'),
                ])
                    ->label('Exportar')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->button(),
                BulkActionGroup::make([
                    static::exportBulkAction(TaskExport::Xlsx, 'Exportar seleccionadas a Excel'),
                    static::exportBulkAction(TaskExport::Pdf, 'Exportar seleccionadas a PDF'),
                    BulkAction::make('resolver')
                        ->label('Resolver seleccionadas')
                        ->color('success')
                        ->authorizeIndividualRecords('update')
                        ->requiresConfirmation()
                        // Las ya implementadas no vuelven atrás y las canceladas no se hicieron.
                        ->action(fn (Collection $records) => $records
                            ->reject(fn (Task $task): bool => $task->estado->isClosed())
                            ->each(fn (Task $task) => $task->update(['estado' => TaskStatus::Resuelta])))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('implementar')
                        ->label('Marcar seleccionadas como implementadas')
                        ->color('teal')
                        ->authorizeIndividualRecords('update')
                        ->requiresConfirmation()
                        ->modalDescription('Confirma que ya están aplicadas en producción.')
                        // Las canceladas no se hicieron: no pueden estar en producción.
                        ->action(fn (Collection $records) => $records
                            ->reject(fn (Task $task): bool => $task->estado === TaskStatus::Cancelada)
                            ->each(fn (Task $task) => $task->update(['estado' => TaskStatus::Implementada])))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->label('Borrar seleccionadas'),
                    RestoreBulkAction::make()->label('Restaurar seleccionadas'),
                    ForceDeleteBulkAction::make()->label('Eliminar definitivamente las seleccionadas'),
                ]),
            ]);
    }

    /** Descarga al momento las tareas que se están viendo: pestaña, proyecto, filtros, búsqueda y orden. */
    protected static function exportAction(string $format, string $label): Action
    {
        return Action::make("exportar-{$format}")
            ->label($label)
            ->icon($format === TaskExport::Pdf ? Heroicon::OutlinedDocumentText : Heroicon::OutlinedTableCells)
            ->modalHeading("Exportar a {$label}")
            ->modalSubmitActionLabel('Descargar')
            ->modalWidth(Width::Large)
            ->schema(static::exportColumnsForm($format))
            ->action(fn (array $data, $livewire): StreamedResponse => app(TaskExport::class)->download(
                $livewire->getTableQueryForExport()->with(['project', 'resolvedBy'])->lazy(),
                $format,
                static::rememberExportColumns($format, $data['columnas']),
                static::exportFileName(),
                static::exportTitle($livewire),
            ));
    }

    protected static function exportBulkAction(string $format, string $label): BulkAction
    {
        return BulkAction::make("exportar-{$format}")
            ->label($label)
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->modalHeading($label)
            ->modalSubmitActionLabel('Descargar')
            ->modalWidth(Width::Large)
            ->schema(static::exportColumnsForm($format))
            ->action(fn (array $data, Collection $records): StreamedResponse => app(TaskExport::class)->download(
                $records->load(['project', 'resolvedBy']),
                $format,
                static::rememberExportColumns($format, $data['columnas']),
                static::exportFileName(),
                'Tareas seleccionadas de '.Filament::getTenant()?->nombre,
            ));
    }

    /**
     * Casillas para elegir las columnas del archivo; vienen marcadas las de la última exportación en ese formato.
     *
     * @return array<CheckboxList>
     */
    protected static function exportColumnsForm(string $format): array
    {
        $export = app(TaskExport::class);

        return [
            CheckboxList::make('columnas')
                ->label('Columnas')
                ->options($export->columns())
                ->default(fn (): array => session(static::exportColumnsSessionKey($format), $export->defaultColumns($format)))
                ->required()
                ->columns(2)
                ->bulkToggleable(),
        ];
    }

    /**
     * @param  array<int, string>  $columns
     * @return list<string>
     */
    protected static function rememberExportColumns(string $format, array $columns): array
    {
        $columns = app(TaskExport::class)->onlyKnownColumns($columns);
        session([static::exportColumnsSessionKey($format) => $columns]);

        return $columns;
    }

    protected static function exportColumnsSessionKey(string $format): string
    {
        return "tareas.exportar.{$format}.columnas";
    }

    protected static function exportFileName(): string
    {
        return 'tareas-'.Str::slug(Filament::getTenant()?->nombre).'-'.now()->format('Y-m-d-His');
    }

    /** Organización, proyecto elegido y pestaña: lo que hay en el PDF. */
    protected static function exportTitle($livewire): string
    {
        $tabs = method_exists($livewire, 'getTabs') ? $livewire->getTabs() : [];

        return collect([
            'Tareas de '.Filament::getTenant()?->nombre,
            filled($livewire->projectId ?? null) ? Project::query()->whereKey($livewire->projectId)->value('nombre') : null,
            ($tabs[$livewire->activeTab ?? null] ?? null)?->getLabel(),
        ])->filter()->implode(' · ');
    }

    /** «Hoy», «1 día», «12 días»…; si está cerrada, su estado. */
    public static function ageLabel(Task $record): string
    {
        if ($record->estado->isClosed()) {
            return $record->estado->label();
        }

        return static::daysText($record->ageDays()) ?? 'Hoy';
    }

    /** Fecha de inicio y, en las cerradas, cuándo se resolvieron, cuánto tardaron y cuándo se implementaron. De las canceladas no se guarda la fecha. */
    public static function ageTooltip(Task $record): string
    {
        $formatter = app(LocalDateTimeFormatter::class);
        $parts = ['Desde '.$formatter->format($record->fecha_inicio)];

        if ($record->estado->isClosed() && $record->estado !== TaskStatus::Cancelada) {
            $days = static::daysText($record->ageDays());

            if ($record->resuelta_en) {
                $parts[] = 'Resuelta el '.$formatter->format($record->resuelta_en)
                    .($days ? " (en {$days})" : ' (el mismo día)');
            } elseif ($days) {
                $parts[] = "Resuelta en {$days}";
            }

            if ($record->implementada_en) {
                $parts[] = 'Implementada el '.$formatter->format($record->implementada_en);
            }
        }

        return implode(' · ', $parts);
    }

    /** "1 día", "N días" o null si es el mismo día. */
    public static function daysText(int $days): ?string
    {
        return match ($days) {
            0 => null,
            1 => '1 día',
            default => "{$days} días",
        };
    }
}
