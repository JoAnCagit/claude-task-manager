<?php

namespace App\Filament\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Password;

/**
 * Edición del perfil propio en una ventana modal, desde el menú de usuario.
 * Para cambiar el correo o la contraseña se pide la contraseña actual.
 */
class EditProfileAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'profile';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Perfil')
            ->icon(Heroicon::OutlinedUserCircle)
            ->modalHeading('Perfil')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Guardar')
            // Quien tiene una contraseña provisional solo puede cambiarla en su página obligatoria.
            ->hidden(fn (): bool => (bool) $this->user()?->must_change_password)
            ->record(fn (): ?User => $this->user())
            ->fillForm(fn (User $record): array => [
                'name' => $record->name,
                'email' => $record->email,
            ])
            ->schema([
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
                    ->unique(ignoreRecord: true)
                    ->live(onBlur: true),
                TextInput::make('password')
                    ->label('Nueva contraseña')
                    ->helperText('Déjala en blanco para mantener la actual.')
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->rule(Password::min(8))
                    ->same('passwordConfirmation')
                    ->validationAttribute('nueva contraseña')
                    ->live(debounce: 500),
                TextInput::make('passwordConfirmation')
                    ->label('Repite la nueva contraseña')
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->required()
                    ->visible(fn (Get $get): bool => filled($get('password'))),
                TextInput::make('currentPassword')
                    ->label('Contraseña actual')
                    ->helperText('Hace falta para cambiar el correo o la contraseña.')
                    ->password()
                    ->revealable()
                    ->autocomplete('current-password')
                    ->required()
                    ->currentPassword()
                    ->visible(fn (Get $get, User $record): bool => filled($get('password')) || $get('email') !== $record->email),
            ])
            ->action(function (User $record, array $data): void {
                $record->name = $data['name'];
                $record->email = $data['email'];

                if (filled($data['password'] ?? null)) {
                    $record->password = $data['password'];
                }

                $record->save();

                // Mantiene válida la sesión actual tras cambiar el hash de la contraseña (AuthenticateSession).
                if ($record->wasChanged('password')) {
                    session()->put('password_hash_'.Filament::getAuthGuard(), $record->getAuthPassword());
                }

                Notification::make()->title('Perfil guardado')->success()->send();
            });
    }

    private function user(): ?User
    {
        /** @var User|null */
        return Filament::auth()->user();
    }
}
