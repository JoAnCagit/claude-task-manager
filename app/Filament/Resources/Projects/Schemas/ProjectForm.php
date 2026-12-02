<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('nombre')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),
                Select::make('estado')
                    ->label('Estado')
                    ->options(ProjectStatus::options())
                    ->default(ProjectStatus::Activo->value)
                    ->required(),
                TextInput::make('carpeta')
                    ->label('Carpeta del código')
                    ->placeholder('p. ej. vuln')
                    ->helperText('Nombre de la carpeta del repositorio. Si pegas la ruta completa, se guarda solo el nombre.')
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state): ?string => Project::normalizeFolder($state))
                    ->columnSpanFull(),
                Textarea::make('descripcion')
                    ->label('Descripción')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }
}
