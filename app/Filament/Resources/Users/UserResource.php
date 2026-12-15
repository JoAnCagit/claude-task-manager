<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Password;

/**
 * Gestión de usuarios. No hay roles: todos tienen los mismos permisos y pueden gestionar a los demás.
 * Los usuarios son globales, así que la lista no depende de la organización activa.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 4;

    public static function getNavigationGroup(): ?string
    {
        return 'Configuración';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            // Único: el inicio de sesión acepta el nombre de usuario además del correo.
            TextInput::make('name')
                ->label('Nombre de usuario')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            TextInput::make('email')
                ->label('Correo electrónico')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            static::provisionalPasswordField()->visibleOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nombre de usuario')->searchable()->sortable(),
                TextColumn::make('email')->label('Correo electrónico')->searchable()->sortable(),
                TextColumn::make('actual')
                    ->label('')
                    ->state(fn (User $record): ?string => $record->is(Filament::auth()->user()) ? 'Tú' : null)
                    ->badge(),
            ])
            ->recordActions([
                EditAction::make()->label('Editar')->iconButton(),
                // La propia contraseña se cambia desde el perfil, sabiendo la actual.
                Action::make('resetPassword')
                    ->label('Restablecer contraseña')
                    ->icon(Heroicon::OutlinedKey)
                    ->iconButton()
                    ->hidden(fn (User $record): bool => $record->is(Filament::auth()->user()))
                    ->modalHeading(fn (User $record): string => "Restablecer la contraseña de {$record->name}")
                    ->modalDescription('Tendrá que cambiarla la próxima vez que entre. Si tiene una sesión abierta, se cerrará, y sus accesos de Claude Code se revocarán.')
                    ->modalSubmitActionLabel('Restablecer')
                    ->schema([static::provisionalPasswordField()])
                    ->action(function (User $record, array $data): void {
                        $record->forceFill([
                            'password' => $data['password'],
                            'must_change_password' => true,
                        ])->save();
                        $record->apiTokens()->delete();

                        Notification::make()->title('Contraseña restablecida')->success()->send();
                    }),
                // Nadie puede eliminarse a sí mismo: así siempre queda al menos un usuario.
                DeleteAction::make()->label('Eliminar')->iconButton()
                    ->hidden(fn (User $record): bool => $record->is(Filament::auth()->user()))
                    ->modalDescription('El usuario dejará de poder entrar. Las organizaciones, proyectos y tareas no se ven afectados.'),
            ])
            ->recordActionsColumnLabel('Acciones')
            ->recordAction(null)
            ->recordUrl(null)
            ->defaultSort('name')
            ->stackedOnMobile();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
        ];
    }

    protected static function provisionalPasswordField(): TextInput
    {
        return TextInput::make('password')
            ->label('Contraseña provisional')
            ->helperText('El usuario tendrá que cambiarla la primera vez que entre.')
            ->password()
            ->revealable()
            ->autocomplete('new-password')
            ->required()
            ->rule(Password::min(8));
    }
}
