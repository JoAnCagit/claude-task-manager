<?php

namespace App\Filament\Pages;

use App\Http\Controllers\SkillInstallerController;
use App\Models\ApiToken;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Conecta el Claude Code de cada miembro del equipo con esta aplicación cuando está en un servidor.
 * Cada usuario gestiona solo sus propios accesos.
 */
class ClaudeCodeAccess extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'Claude Code';

    protected static ?string $title = 'Claude Code';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCommandLine;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'claude-code';

    public static function getNavigationGroup(): ?string
    {
        return 'Configuración';
    }

    public function getSubheading(): ?string
    {
        return 'Conecta tu Claude Code con este servidor para que lea las tareas pendientes, las resuelva y anote aquí lo que hizo.';
    }

    public static function installCommand(): string
    {
        return 'curl -fsSL '.route(SkillInstallerController::ROUTE).' | bash';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Conectar un equipo')
                ->schema([
                    Text::make('1. Crea un acceso abajo, uno por cada equipo que uses, y copia su token.'),
                    Text::make('2. Ejecuta este comando en la terminal de ese equipo (en Windows, en Git Bash) y pega el token cuando lo pida. Púlsalo para copiarlo:'),
                    Text::make(static::installCommand())->fontFamily(FontFamily::Mono)->copyable()->copyMessage('Copiado'),
                    Text::make('3. En el repositorio de un proyecto, pídele a Claude Code: /tareas-pendientes.'),
                    Text::make('Repite el comando para actualizar las skills: si el acceso sigue vigente, no vuelve a pedir el token. Si usas la aplicación solo en tu propio equipo no necesitas un acceso: ejecuta en su carpeta «php artisan tasks:install-skill».'),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ApiToken::query()->whereBelongsTo($this->user()))
            ->heading('Tus accesos')
            ->modelLabel('acceso')
            ->columns([
                TextColumn::make('nombre')->label('Equipo'),
                TextColumn::make('created_at')->label('Creado')->dateTime('d/m/Y H:i'),
                TextColumn::make('ultimo_uso_en')->label('Último uso')->dateTime('d/m/Y H:i')->placeholder('Nunca'),
            ])
            ->headerActions([$this->createTokenAction()])
            ->recordActions([
                DeleteAction::make()
                    ->label('Revocar')
                    ->iconButton()
                    ->modalHeading(fn (ApiToken $record): string => "Revocar el acceso de «{$record->nombre}»")
                    ->modalDescription('El Claude Code de ese equipo dejará de poder leer y escribir tareas.')
                    ->modalSubmitActionLabel('Revocar')
                    ->successNotificationTitle('Acceso revocado'),
            ])
            ->recordActionsColumnLabel('Acciones')
            ->defaultSort('created_at', 'desc')
            ->paginated(false)
            ->emptyStateIcon(Heroicon::OutlinedCommandLine)
            ->emptyStateHeading('Todavía no has conectado ningún equipo')
            ->emptyStateDescription('Crea el primero con «Crear acceso».');
    }

    protected function createTokenAction(): Action
    {
        return Action::make('crear')
            ->label('Crear acceso')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Crear acceso')
            ->modalWidth(Width::Medium)
            ->modalSubmitActionLabel('Crear')
            ->schema([
                TextInput::make('nombre')
                    ->label('Equipo')
                    ->helperText('Un nombre para reconocerlo, por ejemplo «Portátil de la oficina».')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $data): void {
                $this->replaceMountedAction('token', ['token' => ApiToken::issue($this->user(), $data['nombre'])]);
            });
    }

    /** Enseña el token recién creado. No se puede volver a abrir: en la base de datos solo queda su hash. */
    public function tokenAction(): Action
    {
        return Action::make('token')
            ->modalHeading('Copia tu token')
            ->modalDescription('No se volverá a mostrar. Es personal, como una contraseña: no lo compartas ni lo pegues en la conversación con Claude.')
            ->modalWidth(Width::TwoExtraLarge)
            ->closeModalByClickingAway(false)
            ->fillForm(fn (array $arguments): array => ['token' => $arguments['token'] ?? null])
            ->schema([
                TextInput::make('token')
                    ->label('Token')
                    ->readOnly()
                    ->copyable(copyMessage: 'Copiado')
                    ->extraInputAttributes(['style' => 'font-family: monospace;']),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Ya lo he copiado');
    }

    private function user(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
