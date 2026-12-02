<?php

namespace App\Filament\Pages;

use App\Http\Controllers\DownloadBackupController;
use App\Models\Organization;
use App\Services\DatabaseBackup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Number;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Copias de seguridad de la base de datos: crear, verificar, descargar, restaurar y eliminar.
 * Las copias son de toda la base (todas las organizaciones), no solo de la organización actual.
 */
class DatabaseBackups extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'Base de datos';

    protected static ?string $title = 'Base de datos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'base-de-datos';

    public static function getNavigationGroup(): ?string
    {
        return 'Configuración';
    }

    public function getSubheading(): ?string
    {
        return sprintf(
            'Copia automática cada día a las %s. Se conservan las de los últimos %d días, y siempre la más reciente. Las copias incluyen todas las organizaciones.',
            config('backup.time', '02:00'),
            max(1, (int) config('backup.keep_days', 14)),
        );
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->backupRecords())
            ->columns([
                TextColumn::make('fecha')->label('Fecha'),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Automática' => 'gray',
                        'Manual' => 'primary',
                        'Antes de restaurar' => 'warning',
                        'Subida' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('tamano')->label('Tamaño')->alignEnd(),
                TextColumn::make('archivo')->label('Archivo')->color('gray')->fontFamily('mono')->size('sm'),
            ])
            ->headerActions([$this->uploadAction(), $this->createAction()])
            ->recordActions([
                $this->verifyAction(),
                Action::make('descargar')
                    ->label('Descargar')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->iconButton()
                    ->url(fn (array $record): string => DownloadBackupController::url($record['archivo'])),
                $this->restoreAction(),
                $this->deleteAction(),
            ])
            ->recordActionsColumnLabel('Acciones')
            ->paginated(false)
            ->emptyStateIcon(Heroicon::OutlinedCircleStack)
            ->emptyStateHeading('Todavía no hay copias')
            ->emptyStateDescription('Crea la primera con «Crear copia ahora».');
    }

    /** @return array<string, array<string, string>> */
    protected function backupRecords(): array
    {
        $backup = app(DatabaseBackup::class);
        $records = [];

        foreach ($backup->list() as $file) {
            ['date' => $date, 'suffix' => $suffix] = $backup->describe($file);
            $name = basename($file);

            $records[$name] = [
                '__key' => $name,
                'archivo' => $name,
                'fecha' => $date
                    ? $date->setTimezone(config('app.timezone'))->locale('es')->translatedFormat('D d/m/Y H:i')
                    : 'Sin fecha',
                'fecha_corta' => $date ? $date->setTimezone(config('app.timezone'))->format('d/m/Y H:i') : $name,
                'tipo' => match ($suffix) {
                    null => 'Automática',
                    DatabaseBackup::SUFFIX_MANUAL => 'Manual',
                    DatabaseBackup::SUFFIX_SAFETY => 'Antes de restaurar',
                    DatabaseBackup::SUFFIX_UPLOADED => 'Subida',
                    default => ucfirst(str_replace('-', ' ', $suffix)),
                },
                'tamano' => Number::fileSize((int) @filesize($file), precision: 1),
            ];
        }

        return $records;
    }

    protected function createAction(): Action
    {
        return Action::make('crear')
            ->label('Crear copia ahora')
            ->icon(Heroicon::OutlinedPlus)
            ->action(function (DatabaseBackup $backup): void {
                static::allowLongRun();

                try {
                    $file = $backup->create(DatabaseBackup::SUFFIX_MANUAL);
                    $backup->verify($file);
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title('No se pudo crear la copia')->body($e->getMessage())->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Copia creada y verificada')
                    ->body(basename($file).' ('.Number::fileSize(filesize($file), precision: 1).')')
                    ->send();
            })
            ->after(fn () => $this->flushCachedTableRecords());
    }

    /** Sube una copia descargada de esta u otra instalación, para poder verificarla y restaurarla. */
    protected function uploadAction(): Action
    {
        $extension = app(DatabaseBackup::class)->driver() === 'sqlite' ? '.sqlite.gz' : '.sql.gz';
        $maxKb = static::maxUploadKb();

        return Action::make('subir')
            ->label('Subir copia')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalHeading('Subir copia')
            ->modalDescription('La copia se añade a la lista como «Subida». No se restaura: después puedes verificarla y restaurarla desde la lista.')
            ->modalSubmitActionLabel('Subir')
            ->schema([
                FileUpload::make('archivo')
                    ->label('Archivo de copia')
                    ->helperText("Una copia {$extension} descargada de esta u otra instalación. Tamaño máximo: ".Number::fileSize($maxKb * 1024).'.')
                    ->required()
                    ->storeFiles(false)
                    ->maxSize($maxKb),
            ])
            ->action(function (array $data, DatabaseBackup $backup, Action $action): void {
                /** @var TemporaryUploadedFile $upload */
                $upload = $data['archivo'];

                static::allowLongRun();

                try {
                    $file = $backup->import($upload->getRealPath(), $upload->getClientOriginalName());
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('No se ha subido la copia')->body($e->getMessage())->persistent()->send();
                    $action->halt();

                    return;
                } finally {
                    @unlink($upload->getRealPath());
                }

                Notification::make()
                    ->success()
                    ->title('Copia subida y verificada')
                    ->body(basename($file).' ('.Number::fileSize(filesize($file), precision: 1).')')
                    ->send();
            })
            ->after(fn () => $this->flushCachedTableRecords());
    }

    /** Lo más pequeño entre los límites de PHP y el de las subidas temporales de Livewire. */
    protected static function maxUploadKb(): int
    {
        $toKb = function (string $value): int {
            $number = (int) $value;

            return match (strtolower(substr(trim($value), -1))) {
                'g' => $number * 1024 * 1024,
                'm' => $number * 1024,
                'k' => $number,
                default => intdiv($number, 1024),
            };
        };

        $limits = array_filter([
            $toKb((string) ini_get('upload_max_filesize')),
            $toKb((string) ini_get('post_max_size')),
        ]);

        foreach (FileUploadConfiguration::rules() as $rule) {
            if (is_string($rule) && preg_match('/^max:(\d+)$/', $rule, $m)) {
                $limits[] = (int) $m[1];
            }
        }

        return $limits === [] ? 12288 : min($limits);
    }

    protected function verifyAction(): Action
    {
        return Action::make('verificar')
            ->label('Verificar')
            ->tooltip('Carga la copia en una base temporal y cuenta sus registros, sin tocar los datos actuales')
            ->icon(Heroicon::OutlinedShieldCheck)
            ->iconButton()
            ->color('gray')
            ->action(function (array $record, DatabaseBackup $backup): void {
                if (! $file = $this->findOrNotify($record['archivo'])) {
                    return;
                }

                static::allowLongRun();

                try {
                    $counts = $backup->restoreTest($file);
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('La copia no es válida')->body($e->getMessage())->persistent()->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Copia correcta')
                    ->body(sprintf(
                        'La copia del %s contiene %d organizaciones, %d proyectos y %d tareas.',
                        $record['fecha_corta'],
                        $counts['organizations'],
                        $counts['projects'],
                        $counts['tasks'],
                    ))
                    ->persistent()
                    ->send();
            });
    }

    protected function restoreAction(): Action
    {
        return Action::make('restaurar')
            ->label('Restaurar')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->iconButton()
            ->color('warning')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading('Restaurar copia')
            ->modalDescription(fn (array $record): string => "Se reemplazarán todos los datos actuales, de todas las organizaciones, por los de la copia del {$record['fecha_corta']}. Antes se guarda una copia del estado actual, para poder deshacerlo.")
            ->modalSubmitActionLabel('Restaurar')
            ->action(function (array $record, DatabaseBackup $backup): void {
                if (! $file = $this->findOrNotify($record['archivo'])) {
                    return;
                }

                static::allowLongRun();

                try {
                    $backup->verify($file);
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('La copia no es válida, no se ha restaurado')->body($e->getMessage())->persistent()->send();

                    return;
                }

                try {
                    $safety = $backup->create(DatabaseBackup::SUFFIX_SAFETY);
                    $backup->verify($safety);
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()
                        ->danger()
                        ->title('No se pudo guardar una copia del estado actual; no se ha restaurado nada')
                        ->body($e->getMessage().' Si la base actual está dañada, restaura desde la terminal con: php artisan backup:restore '.$file.' --sin-copia')
                        ->persistent()
                        ->send();

                    return;
                }

                try {
                    $backup->restore($file);
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()
                        ->danger()
                        ->title('La restauración falló')
                        ->body($e->getMessage().' El estado anterior está en la copia '.basename($safety).'.')
                        ->persistent()
                        ->send();

                    return;
                }

                $this->keepSessionAfterRestore();

                Notification::make()
                    ->success()
                    ->title('Base de datos restaurada')
                    ->body("Se ha restaurado la copia del {$record['fecha_corta']}. Para deshacerlo, restaura la copia «Antes de restaurar» ".basename($safety).'.')
                    ->persistent()
                    ->send();

                // La organización actual puede no existir en la copia restaurada.
                $tenant = Organization::query()->whereKey(Filament::getTenant()?->getKey())->where('activa', true)->first();
                $this->redirect($tenant ? static::getUrl(tenant: $tenant) : url(Filament::getCurrentOrDefaultPanel()->getPath()));
            });
    }

    protected function deleteAction(): Action
    {
        return Action::make('eliminar')
            ->label('Eliminar')
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Eliminar copia')
            ->modalDescription(fn (array $record): string => "Se borrará la copia del {$record['fecha_corta']} ({$record['archivo']}). Esta acción no se puede deshacer.")
            ->modalSubmitActionLabel('Eliminar')
            ->action(function (array $record, DatabaseBackup $backup): void {
                try {
                    $backup->delete($record['archivo']);
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('No se pudo eliminar la copia')->body($e->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Copia eliminada')->send();
            })
            ->after(fn () => $this->flushCachedTableRecords());
    }

    /** Ruta de la copia, o null (con aviso) si ya no existe, p. ej. porque se borró en otra pestaña. */
    protected function findOrNotify(string $name): ?string
    {
        $file = app(DatabaseBackup::class)->find($name);

        if (! $file) {
            Notification::make()->warning()->title('Esa copia ya no existe')->send();
        }

        return $file;
    }

    /**
     * La restauración reemplaza también la tabla de sesiones: sin esto, la sesión en curso se perdería
     * y habría que volver a entrar. Así se vuelve a guardar al terminar la petición.
     * Si la contraseña del usuario es distinta en la copia, Filament cerrará la sesión igualmente.
     */
    protected function keepSessionAfterRestore(): void
    {
        $handler = session()->getHandler();

        if ($handler instanceof DatabaseSessionHandler) {
            $handler->setExists(false);
        }
    }

    /** Crear, verificar o restaurar una base grande puede pasar del límite de tiempo de PHP. */
    protected static function allowLongRun(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(3600);
        }
    }
}
