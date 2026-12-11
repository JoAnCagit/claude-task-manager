<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount([
                'tasks as pendientes_count' => fn (Builder $query) => $query->active(),
                'tasks as atrasadas_count' => fn (Builder $query) => $query->overdue(),
                'tasks as resueltas_count' => fn (Builder $query) => $query->where('estado', TaskStatus::Resuelta->value),
                'tasks as implementadas_count' => fn (Builder $query) => $query->where('estado', TaskStatus::Implementada->value),
            ]))
            ->columns([
                TextColumn::make('codigo')
                    ->label('Código')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->color('gray'),
                TextColumn::make('nombre')
                    ->label('Proyecto')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('carpeta')
                    ->label('Carpeta')
                    ->placeholder('Sin carpeta')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('descripcion')
                    ->label('Descripción')
                    ->placeholder('Sin descripción')
                    ->wrap()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (?ProjectStatus $state): ?string => $state?->label())
                    ->color(fn (?ProjectStatus $state): string => $state?->color() ?? 'gray')
                    ->sortable(),
                TextColumn::make('pendientes_count')
                    ->label('Pendientes')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('atrasadas_count')
                    ->label('Atrasadas')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('resueltas_count')
                    ->label('Resueltas')
                    ->tooltip('Hechas, pero aún sin aplicar en producción.')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('implementadas_count')
                    ->label('Implementadas')
                    ->alignCenter()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(ProjectStatus::options()),
                TrashedFilter::make()
                    ->label('Eliminados')
                    ->trueLabel('Incluir eliminados')
                    ->falseLabel('Solo eliminados')
                    ->placeholder('Sin eliminados'),
            ])
            ->recordActions([
                ViewAction::make()->label('Ver')->iconButton()
                    ->modalWidth(Width::FiveExtraLarge)
                    ->schema([
                        TextEntry::make('estado')
                            ->label('Estado')
                            ->badge()
                            ->formatStateUsing(fn (?ProjectStatus $state): ?string => $state?->label())
                            ->color(fn (?ProjectStatus $state): string => $state?->color() ?? 'gray'),
                        TextEntry::make('carpeta')
                            ->label('Carpeta del código')
                            ->placeholder('Sin carpeta')
                            ->fontFamily(FontFamily::Mono),
                        TextEntry::make('descripcion')
                            ->label('Descripción')
                            ->placeholder('Sin descripción')
                            ->columnSpanFull(),
                        ViewEntry::make('tareas')
                            ->hiddenLabel()
                            ->view('filament.resources.projects.tasks-by-status')
                            ->columnSpanFull(),
                    ]),
                EditAction::make()->label('Editar')->iconButton(),
                DeleteAction::make()->label('Eliminar')->iconButton()
                    ->modalDescription('El proyecto se archivará y dejará de aparecer en las listas.'),
                RestoreAction::make()->label('Restaurar')->iconButton(),
                ForceDeleteAction::make()->label('Eliminar definitivamente')->iconButton(),
            ])
            ->recordActionsColumnLabel('Acciones')
            ->recordAction(null)
            ->recordUrl(null);
    }
}
