<?php

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskSync;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'codigo' => 'TIE', 'nombre' => 'Tienda', 'estado' => 'activo']);
    $this->ana = User::factory()->create(['name' => 'Ana']);

    $this->make = fn (array $attributes = []): Task => Task::create([
        'organization_id' => $this->org->id, 'project_id' => $this->project->id, 'titulo' => 'Tarea', ...$attributes,
    ]);
});

it('guarda quién la resuelve desde el panel y lo muestra en el detalle', function (): void {
    $task = ($this->make)();
    $this->actingAs($this->ana);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->org);

    Livewire::test(ListTasks::class)->callAction(TestAction::make('resolver')->table($task));

    expect($task->fresh()->resuelta_por)->toBe($this->ana->id);

    Livewire::test(ListTasks::class)
        ->set('activeTab', 'todas')
        ->mountAction(TestAction::make('view')->table($task))
        ->assertMountedActionModalSee(['Resuelta por', 'Ana']);
});

it('guarda el dueño del token al resolver por la API', function (): void {
    $task = ($this->make)();
    User::factory()->create();

    $this->withToken(ApiToken::issue($this->ana, 'Portátil'))
        ->putJson('/api/v1/tareas/TIE-1/resolucion', ['solucion' => 'Hecho'])
        ->assertOk()
        ->assertJsonPath('data.resuelta_por', 'Ana');

    expect($task->fresh()->resuelta_por)->toBe($this->ana->id);
});

it('conserva quién la resolvió si otra persona la implementa', function (): void {
    $this->actingAs($this->ana);
    $task = ($this->make)(['estado' => TaskStatus::Resuelta]);

    $this->actingAs(User::factory()->create());
    $task->update(['estado' => TaskStatus::Implementada]);

    expect($task->fresh()->resuelta_por)->toBe($this->ana->id);
});

it('borra quién la resolvió al reabrirla o cancelarla', function (TaskStatus $status): void {
    $this->actingAs($this->ana);
    $task = ($this->make)(['estado' => TaskStatus::Resuelta]);

    $task->update(['estado' => $status]);

    expect($task->fresh()->resuelta_por)->toBeNull();
})->with([TaskStatus::Pendiente, TaskStatus::Cancelada]);

it('no atribuye la resolución a quien implementa una tarea sin ese dato', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Resuelta]);

    $this->actingAs($this->ana);
    $task->update(['estado' => TaskStatus::Implementada]);

    expect($task->fresh()->resuelta_por)->toBeNull();
});

it('desde la terminal solo la atribuye si hay un único usuario', function (): void {
    $first = ($this->make)();
    $this->artisan('tasks:resolve', ['tarea' => $first->id, 'solucion' => 'Hecho'])->assertSuccessful();

    User::factory()->create();
    $second = ($this->make)();
    $this->artisan('tasks:resolve', ['tarea' => $second->id, 'solucion' => 'Hecho'])->assertSuccessful();

    expect($first->fresh()->resuelta_por)->toBe($this->ana->id)
        ->and($second->fresh()->resuelta_por)->toBeNull();
});

it('conserva la tarea y el nombre al borrar el usuario que la resolvió', function (): void {
    $this->actingAs($this->ana);
    $task = ($this->make)(['estado' => TaskStatus::Resuelta]);

    $this->ana->delete();

    expect($task->fresh()->resuelta_por)->toBeNull()
        ->and($task->fresh()->resolverName())->toBe('Ana');
});

it('al sincronizar empareja por nombre a quien la resolvió', function (mixed $name, bool $found, ?string $shown): void {
    $this->actingAs($this->ana);
    ($this->make)(['estado' => TaskStatus::Resuelta]);
    $payload = app(TaskSync::class)->export($this->org);
    expect($payload['proyectos'][0]['tareas'][0]['resuelta_por'])->toBe('Ana');

    Task::withTrashed()->forceDelete();
    $payload['proyectos'][0]['tareas'][0]['resuelta_por'] = $name;
    app(TaskSync::class)->import($this->org, $payload);

    expect(Task::sole()->resuelta_por)->toBe($found ? $this->ana->id : null)
        ->and(Task::sole()->resolverName())->toBe($shown);
})->with(['existe' => ['Ana', true, 'Ana'], 'no existe' => ['Luis', false, 'Luis'], 'no es texto' => [['Ana'], false, null]]);

it('al sincronizar una edición de la misma resolución sin ese dato, conserva el local', function (): void {
    $this->travelTo(now()->subHours(3)->startOfSecond());
    $this->actingAs($this->ana);
    $task = ($this->make)(['estado' => TaskStatus::Resuelta]);
    $this->travelBack();
    $payload = app(TaskSync::class)->export($this->org);
    unset($payload['proyectos'][0]['tareas'][0]['resuelta_por']);
    $payload['proyectos'][0]['tareas'][0]['titulo'] = 'Editada';
    $payload['proyectos'][0]['tareas'][0]['updated_at'] = now()->subHour()->utc()->format('Y-m-d\TH:i:s\Z');

    app(TaskSync::class)->import($this->org, $payload);

    expect($task->fresh())->titulo->toBe('Editada')->resuelta_por->toBe($this->ana->id);
});

it('vuelve a exportar y muestra en la tabla a quien la resolvió aunque no sea usuario de aquí', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Resuelta, 'resuelta_por_nombre' => 'Luis']);
    $other = ($this->make)(['estado' => TaskStatus::Resuelta, 'resuelta_por' => $this->ana->id]);
    $this->actingAs($this->ana);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->org);

    expect(app(TaskSync::class)->export($this->org)['proyectos'][0]['tareas'][0]['resuelta_por'])->toBe('Luis');

    Livewire::test(ListTasks::class)
        ->set('activeTab', 'todas')
        ->toggleAllTableColumns()
        ->assertTableColumnStateSet('resuelta_por', 'Luis', $task)
        ->sortTable('resuelta_por', 'desc')
        ->assertCanSeeTableRecords([$task, $other], inOrder: true)
        ->searchTable('Luis')
        ->assertCanSeeTableRecords([$task])
        ->assertCanNotSeeTableRecords([$other]);
});

it('borra el nombre de quien la resolvió al reabrirla', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Resuelta, 'resuelta_por_nombre' => 'Luis']);

    $task->update(['estado' => TaskStatus::Pendiente]);

    expect($task->fresh()->resolverName())->toBeNull();
});

it('al reimportar completa quién la resolvió en una tarea que ya estaba aquí sin ese dato', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Resuelta]);
    $updatedAt = $task->fresh()->getRawOriginal('updated_at');
    $payload = app(TaskSync::class)->export($this->org);
    $payload['proyectos'][0]['tareas'][0]['resuelta_por'] = 'Luis';

    expect(app(TaskSync::class)->import($this->org, $payload)['tasks_updated'])->toBe(1)
        ->and($task->fresh()->resolverName())->toBe('Luis')
        ->and($task->fresh()->getRawOriginal('updated_at'))->toBe($updatedAt);

    // Una vez que consta, un archivo que no es más reciente no lo cambia.
    $payload['proyectos'][0]['tareas'][0]['resuelta_por'] = 'Ana';
    app(TaskSync::class)->import($this->org, $payload);

    expect($task->fresh()->resolverName())->toBe('Luis');
});
