<?php

namespace App\Filament\Resources\Organizations;

use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Models\Organization;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lista TODAS las organizaciones (los usuarios son globales), no solo la activa: por eso no se filtra
 * por organización actual. Solo se muestran sus datos (nombre, color, estado), nunca sus tareas.
 */
class OrganizationResource extends Resource
{
    protected static ?string $model = Organization::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'Organizaciones';

    protected static ?string $modelLabel = 'organización';

    protected static ?string $pluralModelLabel = 'organizaciones';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): ?string
    {
        return 'Configuración';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nombre')->label('Nombre')->required()->maxLength(255),
            ColorPicker::make('color')->label('Color')->default('#16A34A')->required(),
            Toggle::make('activa')->label('Activa')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ColorColumn::make('color')->label('Color'),
                TextColumn::make('nombre')->label('Organización')->searchable()->sortable(),
                // Sin el scope de tenencia: si no, solo se contarían los proyectos de la organización activa.
                TextColumn::make('projects_count')
                    ->label('Proyectos')
                    ->counts(['projects' => fn (Builder $query): Builder => $query->withoutGlobalScope(Filament::getTenancyScopeName())])
                    ->alignCenter()
                    ->sortable(),
                IconColumn::make('activa')->label('Activa')->boolean()->sortable(),
                TextColumn::make('actual')
                    ->label('')
                    ->state(fn (Organization $record): ?string => $record->is(Filament::getTenant()) ? 'Actual' : null)
                    ->badge(),
            ])
            ->filters([
                TernaryFilter::make('activa')->label('Activa'),
                TrashedFilter::make()
                    ->label('Eliminados')
                    ->trueLabel('Incluir eliminados')
                    ->falseLabel('Solo eliminados')
                    ->placeholder('Sin eliminados'),
            ])
            ->recordActions([
                Action::make('abrir')
                    ->label('Abrir')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->iconButton()
                    ->visible(fn (Organization $record): bool => $record->activa && ! $record->is(Filament::getTenant()))
                    ->url(fn (Organization $record): string => Filament::getPanel('admin')->getUrl($record)),
                EditAction::make()->label('Editar')->iconButton(),
                // No se puede eliminar la organización en uso: dejaría la sesión sin organización activa.
                DeleteAction::make()->label('Eliminar')->iconButton()
                    ->hidden(fn (Organization $record): bool => $record->is(Filament::getTenant()))
                    ->modalDescription('La organización se archivará y dejará de aparecer en las listas.'),
                RestoreAction::make()->label('Restaurar')->iconButton(),
                ForceDeleteAction::make()->label('Eliminar definitivamente')->iconButton()
                    ->hidden(fn (Organization $record): bool => $record->is(Filament::getTenant()))
                    ->modalDescription('Se borrarán también sus proyectos y tareas. Esta acción no se puede deshacer.'),
            ])
            ->recordActionsColumnLabel('Acciones')
            ->recordAction(null)
            ->recordUrl(null)
            ->defaultSort('nombre')
            ->stackedOnMobile();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrganizations::route('/'),
        ];
    }
}
