<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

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
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                        if ($operation === 'create' && blank($get('codigo')) && filled($state)) {
                            $set('codigo', Project::suggestCode($state, Project::withTrashed()->pluck('codigo')->all()));
                        }
                    }),
                TextInput::make('codigo')
                    ->label('Código')
                    ->placeholder('p. ej. GES')
                    ->helperText('Prefijo de 2 a 6 letras o números que forma el identificador de sus tareas (GES-1, GES-2…). Si lo cambias, cambia el de todas sus tareas.')
                    ->required()
                    ->maxLength(6)
                    ->regex(Project::CODE_PATTERN.'i')
                    ->validationMessages(['regex' => 'Usa de 2 a 6 letras o números, empezando por una letra.'])
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): string => Str::upper(trim((string) $state)))
                    ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace']),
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
