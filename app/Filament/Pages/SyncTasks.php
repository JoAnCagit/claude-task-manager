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
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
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

    public function getSubheading(): string|Htmlable|null
    {
        return new HtmlString('<span style="font-size: 0.75rem; line-height: 1rem;">'.e('Comparte los proyectos y tareas de la organización activa con el resto del equipo mediante un archivo. Quien lo importa recibe lo que falta y actualiza lo que el archivo trae más reciente.').'</span>');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Actions::make([$this->exportAction(), $this->importAction()])->key('acciones'),
            Section::make('Cómo se sincroniza')
                ->schema([
                    Text::make('Se importa siempre en la organización activa. Una tarea nueva se añade y una que ya existe se actualiza solo si la del archivo es más reciente (por ejemplo, al pasarla a resuelta o implementada). Nunca se borra nada.'),
                    Text::make('Si un proyecto del archivo no existe en la organización activa pero sí en otra, no se importa: se avisa para que lo importes desde la organización correcta. Si no existe en ninguna, se crea en la activa.'),
                    Text::make('Las tareas nuevas conservan el código del archivo (p. ej. GES-12). Si aquí ya lo tiene otra tarea, reciben el siguiente número libre y se avisa.'),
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
                Toggle::make('usar_codigos')
                    ->label('Usar los códigos del archivo')
                    ->helperText('Actívalo si los códigos de las tareas no coinciden con los de quien exportó: cambia los de aquí por los del archivo. Las tareas que solo existen aquí pueden recibir otro número.')
                    ->default(false),
            ])
            ->action(function (array $data, TaskSync $sync, Action $action): void {
                /** @var TemporaryUploadedFile $upload */
                $upload = $data['archivo'];

                try {
                    $result = $sync->importJson(Filament::getTenant(), (string) file_get_contents($upload->getRealPath()), (bool) ($data['usar_codigos'] ?? false));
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
                    ).($result['codes_changed'] > 0 ? " Códigos de tarea cambiados: {$result['codes_changed']}." : ''))
                    ->persistent()
                    ->send();

                if ($result['codes_different'] > 0) {
                    Notification::make()
                        ->warning()
                        ->title('Hay códigos que no coinciden')
                        ->body("Tareas con un código distinto al del archivo: {$result['codes_different']}. ".(($data['usar_codigos'] ?? false)
                            ? 'El código del proyecto ya lo usa otro proyecto de esta instalación.'
                            : 'Para igualarlos, vuelve a importarlo con «Usar los códigos del archivo» activado.'))
                        ->persistent()
                        ->send();
                }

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
