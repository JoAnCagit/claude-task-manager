<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Cambio obligatorio de contraseña. El middleware EnsurePasswordIsChanged
 * lleva aquí a quien tenga «must_change_password» y no le deja salir hasta cambiarla.
 */
class ChangePassword extends SimplePage
{
    protected static bool $isDiscovered = false;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        if (! $this->user()->must_change_password) {
            $this->redirect(Filament::getUrl());

            return;
        }

        $this->form->fill();
    }

    public function getTitle(): string
    {
        return 'Cambia tu contraseña';
    }

    public function getHeading(): string
    {
        return 'Cambia tu contraseña';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make('password')
                    ->label('Nueva contraseña')
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->required()
                    ->rule(Password::min(8))
                    ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (Hash::check((string) $value, $this->user()->password)) {
                            $fail('La nueva contraseña tiene que ser distinta de la actual.');
                        }
                    })
                    ->same('passwordConfirmation')
                    ->validationAttribute('nueva contraseña'),
                TextInput::make('passwordConfirmation')
                    ->label('Repite la nueva contraseña')
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->required()
                    ->dehydrated(false),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Estás usando una contraseña provisional. Para continuar, elige una nueva de al menos 8 caracteres.'),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Guardar y continuar')->submit('save'),
                    ])->fullWidth(),
                    Actions::make([
                        Action::make('logout')
                            ->label('Cerrar sesión')
                            ->link()
                            ->color('gray')
                            ->action(fn () => $this->logout()),
                    ])->alignCenter(),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = $this->user();

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
        ])->save();

        // Mantiene la sesión actual válida tras cambiar el hash de la contraseña (AuthenticateSession).
        Filament::auth()->login($user);
        session()->regenerate();

        Notification::make()->title('Contraseña cambiada')->success()->send();

        $this->redirect(Filament::getUrl());
    }

    public function logout(): void
    {
        Filament::auth()->logout();
        session()->invalidate();
        session()->regenerateToken();

        $this->redirect(Filament::getLoginUrl());
    }

    private function user(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
