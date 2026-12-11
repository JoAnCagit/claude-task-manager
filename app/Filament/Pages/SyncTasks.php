<?php

namespace App\Filament\Pages;

use App\Models\Project;
use App\Services\TaskSync;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportar e importar proyectos y tareas de la organización activa en un archivo, para compartirlos entre instalaciones del equipo.
 */
class SyncTasks extends Page
{
    protected static ?string $navigationLabel = 'Sincronizar tareas';

    protected static ?string $title = 'Sincronizar tareas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'sincronizar';

    public static function getNavigationGroup(): ?string
    {
        return 'Tareas';
    }

    public function getSubheading(): ?string
    {
        return 'Comparte los proyectos y tareas de la organización activa con el resto del equipo mediante un archivo. Quien lo importa recibe lo que falta y actualiza lo que el archivo trae más reciente.';
    }

    protected function getHeaderActions(): array
    {
        return [$this->importAction(), $this->exportAction()];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cómo se sincroniza')
                ->schema([
                    Text::make('Primera vez: quien lidera el equipo exporta los proyectos (sin fecha) y cada miembro los importa en su instalación.'),
                    Text::make('Después: cualquiera exporta sus novedades indicando «Solo cambios desde» y los demás las importan.'),
                    Text::make('Se importa siempre en la organización activa. Una tarea nueva se añade y una que ya existe se actualiza solo si la del archivo es más reciente (por ejemplo, al pasarla a resuelta o implementada). Nunca se borra nada.'),
                    Text::make('Si un proyecto del archivo no existe en la organización activa pero sí en otra, no se importa: se avisa para que lo importes desde la organización correcta. Si no existe en ninguna, se crea en la activa.'),
                    Text::make('Las capturas de pantalla de las tareas no viajan en el archivo.'),
                ]),
        ]);
    }

    protected function exportAction(): Action
    {
        return Action::make('exportar')
            ->label('Exportar')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->modalHeading('Exportar proyectos y tareas')
            ->modalDescription(fn (): string => 'Genera un archivo JSON con proyectos de «'.Filament::getTenant()?->nombre.'» para pasarlo al resto del equipo.')
            ->modalSubmitActionLabel('Exportar')
            ->fillForm(fn (): array => ['proyectos' => $this->projectOptions()->keys()->all()])
            ->schema([
                Select::make('proyectos')
                    ->label('Proyectos')
                    ->options(fn (): array => $this->projectOptions()->all())
                    ->multiple()
                    ->required(),
                DatePicker::make('desde')
                    ->label('Solo cambios desde')
                    ->helperText('Déjalo vacío para exportar todo (la primera vez). Si lo indicas, solo van las tareas creadas o modificadas desde ese día.')
                    ->maxDate(now()),
            ])
            ->action(function (array $data, TaskSync $sync): StreamedResponse {
                $since = filled($data['desde'] ?? null)
                    ? Carbon::parse($data['desde'], config('app.timezone'))->startOfDay()
                    : null;
                $json = $sync->exportJson(Filament::getTenant(), array_map('intval', $data['proyectos']), $since);
                $name = 'tareas-'.Str::slug(Filament::getTenant()->nombre).'-'.now()->format('Y-m-d-His').($since ? '-cambios' : '').'.json';

                return response()->streamDownload(function () use ($json): void {
                    echo $json;
                }, $name, ['Content-Type' => 'application/json']);
            });
    }

    protected function importAction(): Action
    {
        return Action::make('importar')
            ->label('Importar')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalHeading('Importar proyectos y tareas')
            ->modalDescription(fn (): string => 'Se importa en la organización «'.Filament::getTenant()?->nombre.'»: se añade lo que no existe y se actualiza lo que el archivo trae más reciente. No se borra nada.')
            ->modalSubmitActionLabel('Importar')
            ->schema([
                FileUpload::make('archivo')
                    ->label('Archivo exportado')
                    ->helperText('Un archivo .json generado con «Exportar» en otra instalación.')
                    ->acceptedFileTypes(['application/json', 'text/plain', '.json'])
                    ->required()
                    ->storeFiles(false)
                    ->maxSize(20480),
            ])
            ->action(function (array $data, TaskSync $sync, Action $action): void {
                /** @var TemporaryUploadedFile $upload */
                $upload = $data['archivo'];

                try {
                    $result = $sync->importJson(Filament::getTenant(), (string) file_get_contents($upload->getRealPath()));
                } catch (InvalidArgumentException $e) {
                    Notification::make()->danger()->title('No se ha importado el archivo')->body($e->getMessage())->persistent()->send();
                    $action->halt();

                    return;
                } finally {
                    @unlink($upload->getRealPath());
                }

                Notification::make()
                    ->success()
                    ->title('Importación terminada')
                    ->body(sprintf(
                        'Tareas: %d nuevas, %d actualizadas, %d sin cambios. Proyectos: %d nuevos, %d actualizados.',
                        $result['tasks_created'],
                        $result['tasks_updated'],
                        $result['tasks_unchanged'],
                        $result['projects_created'],
                        $result['projects_updated'],
                    ))
                    ->persistent()
                    ->send();

                if ($result['elsewhere'] !== []) {
                    Notification::make()
                        ->warning()
                        ->title('Proyectos que pertenecen a otra organización')
                        ->body(collect($result['elsewhere'])
                            ->map(fn (array $item): string => '«'.e($item['project']).'» ya existe en «'.e($item['organization']).'»')
                            ->implode('<br>').'<br>No se han importado aquí: cambia a esa organización e importa el archivo desde allí.')
                        ->persistent()
                        ->send();
                }

                if ($result['skipped'] !== []) {
                    $skipped = $result['skipped'];

                    Notification::make()
                        ->warning()
                        ->title('Omitido en la importación')
                        ->body(e(implode(' ', array_slice($skipped, 0, 5))).(count($skipped) > 5 ? ' (y '.(count($skipped) - 5).' más)' : ''))
                        ->persistent()
                        ->send();
                }
            });
    }

    /** @return Collection<int, string> */
    protected function projectOptions(): Collection
    {
        return Project::query()
            ->where('organization_id', Filament::getTenant()?->getKey())
            ->orderBy('nombre')
            ->pluck('nombre', 'id');
    }
}
