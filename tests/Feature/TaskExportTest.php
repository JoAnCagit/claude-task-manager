<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskExport;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

uses(RefreshDatabase::class);

function exportedTask(Organization $org, Project $project, string $titulo, TaskStatus $estado = TaskStatus::Pendiente, ?string $descripcion = null): Task
{
    return Task::create([
        'organization_id' => $org->id,
        'project_id' => $project->id,
        'titulo' => $titulo,
        'estado' => $estado,
        'descripcion' => $descripcion,
    ]);
}

/**
 * Filas del Excel descargado y el XML de su hoja.
 *
 * @return array{rows: list<list<mixed>>, xml: string}
 */
function downloadedXlsx(Testable $component): array
{
    $path = tempnam(sys_get_temp_dir(), 'tareas').'.xlsx';
    file_put_contents($path, base64_decode(data_get($component->effects, 'download.content')));

    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator()->current()->getRowIterator() as $row) {
        $rows[] = $row->toArray();
    }
    $reader->close();

    $zip = new ZipArchive;
    $zip->open($path);
    $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    return ['rows' => $rows, 'xml' => $xml];
}

/** Captura los datos con los que se pinta el PDF. */
function capturePdfData(): ArrayObject
{
    $captured = new ArrayObject;
    View::creator('pdf.tareas', fn ($view) => $captured->exchangeArray($view->getData()));

    return $captured;
}

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto A', 'estado' => 'activo', 'codigo' => 'PRA']);

    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->org);
});

it('descarga en Excel las tareas de la pestaña y el proyecto que se están viendo, sin las de otras organizaciones', function (): void {
    $this->travelTo(Carbon::parse('2026-12-22 09:30:15'));
    exportedTask($this->org, $this->project, 'Pendiente');
    exportedTask($this->org, $this->project, 'Resuelta', TaskStatus::Resuelta);
    exportedTask($this->org, Project::create(['organization_id' => $this->org->id, 'nombre' => 'Otro', 'estado' => 'activo']), 'De otro proyecto');
    $otraOrg = Organization::create(['nombre' => 'Org B', 'color' => '#DC2626', 'activa' => true]);
    exportedTask($otraOrg, Project::create(['organization_id' => $otraOrg->id, 'nombre' => 'Proyecto B', 'estado' => 'activo']), 'Ajena');

    $component = Livewire::test(ListTasks::class)
        ->set('projectId', (string) $this->project->id)
        ->set('activeTab', 'sin-resolver')
        ->callAction(TestAction::make('exportar-xlsx')->table())
        ->assertFileDownloaded('tareas-org-a-2026-12-22-093015.xlsx');

    expect(array_column(downloadedXlsx($component)['rows'], 1))->toBe(['Tarea', 'Pendiente']);
});

it('descarga en Excel solo las tareas seleccionadas', function (): void {
    exportedTask($this->org, $this->project, 'Sin seleccionar');
    $seleccionada = exportedTask($this->org, $this->project, 'Seleccionada');

    $component = Livewire::test(ListTasks::class)
        ->selectTableRecords([$seleccionada->id])
        ->callAction(TestAction::make('exportar-xlsx')->table()->bulk());

    expect(array_column(downloadedXlsx($component)['rows'], 1))->toBe(['Tarea', 'Seleccionada']);
});

it('escribe en el Excel como texto los valores que empiezan por «=»', function (): void {
    exportedTask($this->org, $this->project, '=SUMA(A1)');

    $xlsx = downloadedXlsx(Livewire::test(ListTasks::class)->callAction(TestAction::make('exportar-xlsx')->table()));

    expect($xlsx['rows'][1][1])->toBe('=SUMA(A1)')
        ->and($xlsx['xml'])->not->toContain('<f>');
});

it('descarga en PDF las tareas que se están viendo, con la organización, el proyecto y la pestaña en el título', function (): void {
    $this->travelTo(Carbon::parse('2026-12-22 09:30:15'));
    $pendiente = exportedTask($this->org, $this->project, 'Pendiente');
    exportedTask($this->org, $this->project, 'Resuelta', TaskStatus::Resuelta);
    $pdf = capturePdfData();

    $component = Livewire::test(ListTasks::class)
        ->set('projectId', (string) $this->project->id)
        ->set('activeTab', 'sin-resolver')
        ->callAction(TestAction::make('exportar-pdf')->table())
        ->assertFileDownloaded('tareas-org-a-2026-12-22-093015.pdf');

    expect(base64_decode(data_get($component->effects, 'download.content')))->toStartWith('%PDF')
        ->and($pdf['title'])->toBe('Tareas de Org A · Proyecto A · Sin resolver')
        ->and(array_keys($pdf['columns']))->toBe(['codigo', 'titulo', 'descripcion', 'proyecto', 'tipo', 'estado', 'prioridad', 'esperando_a', 'fecha_inicio', 'fecha_limite'])
        ->and($pdf['tasks']->pluck('id')->all())->toBe([$pendiente->id]);
});

it('descarga en PDF solo las tareas seleccionadas', function (): void {
    exportedTask($this->org, $this->project, 'Sin seleccionar');
    $seleccionada = exportedTask($this->org, $this->project, 'Seleccionada');
    $pdf = capturePdfData();

    Livewire::test(ListTasks::class)
        ->selectTableRecords([$seleccionada->id])
        ->callAction(TestAction::make('exportar-pdf')->table()->bulk())
        ->assertFileDownloaded();

    expect($pdf['title'])->toBe('Tareas seleccionadas de Org A')
        ->and($pdf['tasks']->pluck('id')->all())->toBe([$seleccionada->id]);
});

it('descarga en Excel solo las columnas elegidas, en su orden habitual', function (): void {
    exportedTask($this->org, $this->project, 'Revisar');

    $component = Livewire::test(ListTasks::class)
        ->callAction(TestAction::make('exportar-xlsx')->table(), data: ['columnas' => ['estado', 'titulo']])
        ->assertHasNoFormErrors();

    expect(downloadedXlsx($component)['rows'])->toBe([['Tarea', 'Estado'], ['Revisar', 'Pendiente']]);
});

it('no descarga nada si no se elige ninguna columna', function (): void {
    Livewire::test(ListTasks::class)
        ->callAction(TestAction::make('exportar-xlsx')->table(), data: ['columnas' => []])
        ->assertHasFormErrors(['columnas' => 'required'])
        ->assertNoFileDownloaded();
});

it('propone las columnas de la última exportación en ese formato', function (): void {
    exportedTask($this->org, $this->project, 'Revisar');

    Livewire::test(ListTasks::class)
        ->callAction(TestAction::make('exportar-xlsx')->table(), data: ['columnas' => ['titulo', 'prioridad']]);
    $component = Livewire::test(ListTasks::class)
        ->callAction(TestAction::make('exportar-xlsx')->table());
    $pdf = capturePdfData();
    Livewire::test(ListTasks::class)
        ->callAction(TestAction::make('exportar-pdf')->table());

    expect(downloadedXlsx($component)['rows'][0])->toBe(['Tarea', 'Prioridad'])
        ->and(array_keys($pdf['columns']))->toContain('codigo', 'fecha_limite');
});

it('pone en el PDF la descripción debajo del título solo si se eligen las dos columnas', function (): void {
    $task = exportedTask($this->org, $this->project, 'Revisar', descripcion: 'Detalle');
    $render = fn (array $columns): string => view('pdf.tareas', [
        'tasks' => collect([$task->load('project')]),
        'columns' => $columns,
        'title' => 'Tareas',
        'generatedAt' => now(),
        'export' => app(TaskExport::class),
    ])->render();

    expect($render(['titulo' => 'Tarea', 'descripcion' => 'Descripción']))
        ->not->toContain('<th>Descripción</th>')
        ->toContain('<div class="descripcion">Detalle</div>')
        ->and($render(['codigo' => 'Código', 'descripcion' => 'Descripción']))
        ->toContain('<th>Descripción</th>')
        ->not->toContain('<div class="descripcion">');
});

it('escapa en el PDF el texto de las tareas', function (): void {
    $task = exportedTask($this->org, $this->project, '<b>Título</b>', descripcion: "<script>alert('x')</script>\nSegunda línea");

    $html = view('pdf.tareas', [
        'tasks' => collect([$task->load('project')]),
        'columns' => ['titulo' => 'Tarea', 'descripcion' => 'Descripción'],
        'title' => 'Tareas',
        'generatedAt' => now(),
        'export' => app(TaskExport::class),
    ])->render();

    expect($html)
        ->toContain('&lt;b&gt;Título&lt;/b&gt;')
        ->toContain('&lt;script&gt;')
        ->not->toContain("<script>alert('x')</script>")
        ->toContain('<br />');
});

it('exporta cada tarea con etiquetas legibles y fechas en la zona horaria de la aplicación', function (): void {
    // Bogotá: UTC-5 todo el año, sin horario de verano.
    config(['app.timezone' => 'America/Bogota']);

    $task = Task::make([
        'numero' => 7,
        'titulo' => 'Arreglar el login',
        'tipo' => TaskType::Correccion,
        'estado' => TaskStatus::Resuelta,
        'prioridad' => TaskPriority::Alta,
        'fecha_inicio' => Carbon::parse('2026-12-01'),
        'fecha_limite' => Carbon::parse('2026-12-23 03:00', 'UTC'),
        'resuelta_en' => Carbon::parse('2026-12-20 15:30', 'UTC'),
        'solucion' => 'Se corrigió la sesión.',
    ])->setRelation('project', Project::make(['nombre' => 'Proyecto A', 'codigo' => 'PRA']))->setRelation('resolvedBy', User::make(['name' => 'Ana']));

    $export = app(TaskExport::class);

    expect($export->row($task, array_keys($export->columns())))->toBe([
        'PRA-7', 'Arreglar el login', null, 'Proyecto A', 'Corrección de error', 'Resuelta', 'Alta', null,
        '01/12/2026', '22/12/2026', '20/12/2026 10:30', 'Ana', null, null, 'Se corrigió la sesión.',
    ]);
});
