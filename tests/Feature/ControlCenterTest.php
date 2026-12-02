<?php

use App\Enums\TaskStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TaskBoard;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Filament\Resources\Tasks\Schemas\TaskInfolist;
use App\Filament\Widgets\OverdueTasksWidget;
use App\Filament\Widgets\TaskStatsOverviewWidget;
use App\Filament\Widgets\WaitingTasksWidget;
use App\Livewire\QuickCapture;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto A', 'estado' => 'activo']);

    $this->actingAs($this->user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->org);

    $this->make = fn (array $a = []) => Task::create($a + [
        'organization_id' => $this->org->id, 'project_id' => $this->project->id, 'titulo' => 'Tarea',
    ]);
});

it('crea una tarea desde la lista con el formulario', function (): void {
    Livewire::test(ListTasks::class)
        ->callAction('create', ['titulo' => 'Preparar informe', 'project_id' => $this->project->id, 'estado' => 'pendiente', 'prioridad' => 'alta'])
        ->assertHasNoActionErrors();

    $task = Task::firstWhere('titulo', 'Preparar informe');
    expect($task->organization_id)->toBe($this->org->id)->and($task->prioridad->value)->toBe('alta');
});

it('la captura rápida crea una tarea pendiente en el proyecto elegido', function (): void {
    Livewire::test(QuickCapture::class)
        ->mountAction('capture')
        ->setActionData(['titulo' => 'Llamar al proveedor', 'project_id' => $this->project->id])
        ->callMountedAction();

    expect(Task::firstWhere('titulo', 'Llamar al proveedor')->estado)->toBe(TaskStatus::Pendiente);
});

it('la lista oculta las resueltas por defecto y permite resolver', function (): void {
    $open = ($this->make)(['titulo' => 'Abierta']);
    $done = ($this->make)(['titulo' => 'Cerrada', 'estado' => TaskStatus::Resuelta]);

    Livewire::test(ListTasks::class)
        ->assertCanSeeTableRecords([$open])->assertCanNotSeeTableRecords([$done])
        ->callAction(TestAction::make('resolver')->table($open));

    expect($open->fresh()->estado)->toBe(TaskStatus::Resuelta);
});

it('permite borrar una tarea', function (): void {
    $task = ($this->make)();

    Livewire::test(ListTasks::class)->callAction(TestAction::make('delete')->table($task));

    expect(Task::find($task->id))->toBeNull();
});

it('el tablero mueve tarjetas y pide a qué se espera', function (): void {
    $task = ($this->make)();

    $page = Livewire::test(TaskBoard::class)->call('moveTask', $task->id, 'esperando');
    expect($task->fresh()->estado)->toBe(TaskStatus::Pendiente);

    $page->callMountedAction()->assertHasActionErrors(['esperando_a' => 'required']);
    $page->setActionData(['esperando_a' => 'Ana'])->callMountedAction();

    expect($task->fresh()->estado)->toBe(TaskStatus::Esperando)->and($task->fresh()->esperando_a)->toBe('Ana');

    Livewire::test(TaskBoard::class)->call('moveTask', $task->id, 'resuelta');
    expect($task->fresh()->resuelta_en)->not->toBeNull();
});

it('el tablero no muestra tareas de otras organizaciones', function (): void {
    $other = Organization::create(['nombre' => 'Org B', 'color' => '#2563EB', 'activa' => true]);
    $foreign = Project::create(['organization_id' => $other->id, 'nombre' => 'Ajeno', 'estado' => 'activo']);
    ($this->make)(['titulo' => 'Mía']);
    Task::create(['organization_id' => $other->id, 'project_id' => $foreign->id, 'titulo' => 'Ajena']);

    Livewire::test(TaskBoard::class)->assertSee('Mía')->assertDontSee('Ajena');
});

it('la página Hoy muestra atrasadas, esperando y avisos de días de espera', function (): void {
    ($this->make)(['titulo' => 'Vencida', 'fecha_limite' => now()->subDay()]);
    ($this->make)(['titulo' => 'Depende', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Banco', 'esperando_desde' => now()->subDays(5)]);

    $this->get(Dashboard::getUrl())->assertOk();
    Livewire::test(OverdueTasksWidget::class)->assertSee('Vencida');
    Livewire::test(WaitingTasksWidget::class)->assertSee('Depende')->assertSee('Banco');
});

it('los KPI cuentan el total, las resueltas y las implementadas', function (): void {
    ($this->make)(['estado' => TaskStatus::Pendiente]);
    ($this->make)(['estado' => TaskStatus::Resuelta]);
    ($this->make)(['estado' => TaskStatus::Resuelta]);
    ($this->make)(['estado' => TaskStatus::Implementada]);

    $stats = collect(Livewire::test(TaskStatsOverviewWidget::class)->invade()->getCachedStats())
        ->mapWithKeys(fn ($stat): array => [$stat->getLabel() => $stat->getValue()]);

    expect($stats['Total de tareas'])->toBe(4)
        ->and($stats['Resueltas'])->toBe(2)
        ->and($stats['Implementadas'])->toBe(1);
});

it('la lista de proyectos cuenta pendientes, atrasadas y resueltas', function (): void {
    ($this->make)();
    ($this->make)(['fecha_limite' => now()->subDay()]);
    ($this->make)(['estado' => TaskStatus::Resuelta]);

    $record = Livewire::test(ListProjects::class)->instance()->getTableRecords()->first();

    expect($record->pendientes_count)->toBe(2)->and($record->atrasadas_count)->toBe(1)->and($record->resueltas_count)->toBe(1);
});

it('el detalle del proyecto se abre en modal y agrupa las tareas por estado', function (): void {
    ($this->make)(['titulo' => 'En marcha', 'estado' => TaskStatus::EnCurso]);
    ($this->make)(['titulo' => 'Espera', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Luis']);

    Livewire::test(ListProjects::class)
        ->mountTableAction('view', $this->project)
        ->assertHasNoTableActionErrors();

    $html = view('filament.resources.projects.tasks-by-status', ['getRecord' => fn () => $this->project])->render();

    expect($html)->toContain('En marcha')->toContain('Esperando a Luis')
        ->and(strpos($html, 'En curso'))->toBeLessThan(strpos($html, 'Esperando'));
});

it('el tablero ordena por prioridad y después por fecha límite', function (): void {
    ($this->make)(['titulo' => 'Normal pronto', 'prioridad' => 'normal', 'fecha_limite' => now()->addDay()]);
    ($this->make)(['titulo' => 'Alta tarde', 'prioridad' => 'alta', 'fecha_limite' => now()->addDays(9)]);
    ($this->make)(['titulo' => 'Alta pronto', 'prioridad' => 'alta', 'fecha_limite' => now()->addDays(2)]);
    ($this->make)(['titulo' => 'Baja', 'prioridad' => 'baja', 'fecha_limite' => now()]);
    ($this->make)(['titulo' => 'Alta sin fecha', 'prioridad' => 'alta']);

    $titles = Livewire::test(TaskBoard::class)->instance()->board()['pendiente']['tasks']->pluck('titulo')->all();

    expect($titles)->toBe(['Alta pronto', 'Alta tarde', 'Alta sin fecha', 'Normal pronto', 'Baja']);
});

it('muestra los detalles de una tarea en el modal "Ver detalles"', function (): void {
    $task = ($this->make)([
        'titulo' => 'Revisar contrato', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Asesoría', 'descripcion' => 'Falta la firma',
        'fecha_inicio' => now()->subDays(3)->toDateString(),
    ]);

    $page = Livewire::test(ListTasks::class)
        ->mountTableAction('view', $task)
        ->assertHasNoTableActionErrors()
        ->instance();

    $html = Schema::make($page)->components(TaskInfolist::components())->record($task)->toHtml();

    expect($html)->toContain('Proyecto A')->toContain('Esperando a')->toContain('Asesoría')
        ->toContain('Falta la firma')->toContain('3 días')->not->toContain('Implementada el');
});

it('la lista de tareas oculta por defecto la columna Capturas', function (): void {
    ($this->make)();

    Livewire::test(ListTasks::class)
        ->assertCanNotRenderTableColumn('imagenes')
        ->assertCanRenderTableColumn('titulo');
});
