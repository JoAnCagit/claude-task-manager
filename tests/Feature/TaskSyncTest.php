<?php

use App\Enums\TaskStatus;
use App\Filament\Pages\SyncTasks;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskSync;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Equipo', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'API', 'carpeta' => 'api', 'estado' => 'activo']);

    $this->task = fn (array $attributes = []): Task => Task::create([
        'organization_id' => $this->org->id, 'project_id' => $this->project->id, 'titulo' => 'Tarea', ...$attributes,
    ]);

    /** Deja la base vacía salvo la organización, como la instalación de otro miembro del equipo. */
    $this->wipe = function (): void {
        Task::withTrashed()->forceDelete();
        Project::withTrashed()->forceDelete();
    };

    $this->later = fn (int $hours = 1): string => now()->addHours($hours)->utc()->format('Y-m-d\TH:i:s\Z');
});

it('asigna un uuid a organizaciones, proyectos y tareas', function (): void {
    $task = ($this->task)();

    expect($this->org->uuid)->toBeUuid()
        ->and($this->project->uuid)->toBeUuid()
        ->and($task->uuid)->toBeUuid()
        ->and($task->getKey())->toBeInt();
});

it('una organización sin el proyecto lo crea con todas sus tareas', function (): void {
    ($this->task)(['titulo' => 'Primera', 'estado' => TaskStatus::Resuelta, 'causa' => 'c', 'solucion' => 's']);
    ($this->task)(['titulo' => 'Segunda', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Cliente']);
    $json = app(TaskSync::class)->exportJson($this->org);
    $uuid = Task::where('titulo', 'Primera')->value('uuid');

    ($this->wipe)();
    $result = app(TaskSync::class)->importJson($this->org, $json);

    expect($result)->toMatchArray(['projects_created' => 1, 'tasks_created' => 2, 'elsewhere' => [], 'skipped' => []]);

    $imported = Task::where('uuid', $uuid)->firstOrFail();
    expect($imported->estado)->toBe(TaskStatus::Resuelta)
        ->and($imported->solucion)->toBe('s')
        ->and($imported->resuelta_en)->not->toBeNull()
        ->and($imported->organization_id)->toBe($this->org->id)
        ->and($imported->project->carpeta)->toBe('api');
});

it('importa en la organización indicada aunque el archivo viniera de otra', function (): void {
    ($this->task)();
    $payload = app(TaskSync::class)->export($this->org);
    ($this->wipe)();
    $mine = Organization::create(['nombre' => 'Mi equipo', 'color' => '#000000', 'activa' => true]);

    app(TaskSync::class)->import($mine, $payload);

    expect(Project::sole()->organization_id)->toBe($mine->id)
        ->and(Task::sole()->organization_id)->toBe($mine->id);
});

it('actualiza una tarea existente solo si la del archivo es más reciente', function (): void {
    $this->travelTo(now()->subHours(3));
    $task = ($this->task)(['titulo' => 'Pendiente de revisar']);
    $this->travelBack();
    $payload = app(TaskSync::class)->export($this->org);

    // Otro miembro la resuelve más tarde (pero ya pasó: las fechas futuras se recortan).
    $payload['proyectos'][0]['tareas'][0]['estado'] = 'resuelta';
    $payload['proyectos'][0]['tareas'][0]['solucion'] = 'Hecho';
    $payload['proyectos'][0]['tareas'][0]['resuelta_en'] = ($this->later)(-1);
    $payload['proyectos'][0]['tareas'][0]['updated_at'] = ($this->later)(-1);

    $result = app(TaskSync::class)->import($this->org, $payload);

    expect($result['tasks_updated'])->toBe(1)->and($result['tasks_created'])->toBe(0);
    expect($task->fresh())->estado->toBe(TaskStatus::Resuelta)->solucion->toBe('Hecho');

    // Importar de nuevo ese mismo archivo no cambia nada, y uno más antiguo tampoco pisa lo local.
    expect(app(TaskSync::class)->import($this->org, $payload)['tasks_unchanged'])->toBe(1);

    $payload['proyectos'][0]['tareas'][0]['estado'] = 'pendiente';
    $payload['proyectos'][0]['tareas'][0]['updated_at'] = ($this->later)(-24);
    app(TaskSync::class)->import($this->org, $payload);

    expect($task->fresh()->estado)->toBe(TaskStatus::Resuelta);
});

it('no modifica updated_at al importar ni al exportar', function (): void {
    $task = ($this->task)();
    $updatedAt = $task->fresh()->getRawOriginal('updated_at');
    $this->travel(2)->hours();

    app(TaskSync::class)->import($this->org, app(TaskSync::class)->export($this->org));

    expect($task->fresh()->getRawOriginal('updated_at'))->toBe($updatedAt);
});

it('empareja por nombre el proyecto de la organización activa cuando el uuid no coincide', function (): void {
    ($this->task)(['titulo' => 'Del líder']);
    $payload = app(TaskSync::class)->export($this->org);

    // El miembro ya tenía su propio proyecto «api» en la organización activa.
    ($this->wipe)();
    $local = Project::create(['organization_id' => $this->org->id, 'nombre' => 'api', 'estado' => 'activo']);

    $result = app(TaskSync::class)->import($this->org, $payload);

    expect($result)->toMatchArray(['projects_created' => 0, 'tasks_created' => 1, 'elsewhere' => []])
        ->and(Project::count())->toBe(1)
        ->and($local->fresh()->uuid)->toBe($payload['proyectos'][0]['uuid']);
});

it('no importa un proyecto que existe en otra organización y avisa de cuál', function (string $match): void {
    ($this->task)(['titulo' => 'Del líder']);
    $payload = app(TaskSync::class)->export($this->org);
    $active = Organization::create(['nombre' => 'Activa', 'color' => '#000000', 'activa' => true]);

    if ($match === 'nombre') {
        // En esta instalación el proyecto se creó por su cuenta, con otro uuid.
        ($this->wipe)();
        Project::create(['organization_id' => $this->org->id, 'nombre' => 'API', 'estado' => 'activo']);
    }

    $result = app(TaskSync::class)->import($active, $payload);

    expect($result['elsewhere'])->toBe([['project' => 'API', 'organization' => 'Equipo']])
        ->and($result['projects_created'] + $result['tasks_created'])->toBe(0)
        ->and(Project::where('organization_id', $active->id)->count())->toBe(0);
})->with(['por uuid' => 'uuid', 'por nombre' => 'nombre']);

it('crea el proyecto en la organización activa si no existe en ninguna', function (): void {
    ($this->task)(['titulo' => 'Nueva']);
    $payload = app(TaskSync::class)->export($this->org);
    ($this->wipe)();
    $active = Organization::create(['nombre' => 'Activa', 'color' => '#000000', 'activa' => true]);

    $result = app(TaskSync::class)->import($active, $payload);

    expect($result)->toMatchArray(['projects_created' => 1, 'tasks_created' => 1, 'elsewhere' => []])
        ->and(Project::sole()->organization_id)->toBe($active->id);
});

it('ignora las organizaciones inactivas al buscar el proyecto en otras', function (): void {
    ($this->task)();
    $payload = app(TaskSync::class)->export($this->org);
    $this->org->update(['activa' => false]);
    ($this->wipe)();
    Project::create(['organization_id' => $this->org->id, 'nombre' => 'API', 'estado' => 'activo']);
    $active = Organization::create(['nombre' => 'Activa', 'color' => '#000000', 'activa' => true]);

    $result = app(TaskSync::class)->import($active, $payload);

    expect($result['elsewhere'])->toBe([])->and($result['projects_created'])->toBe(1);
});

it('exporta solo los proyectos elegidos', function (): void {
    $other = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Web', 'estado' => 'activo']);

    $names = collect(app(TaskSync::class)->export($this->org, [$other->id])['proyectos'])->pluck('nombre');

    expect($names->all())->toBe(['Web']);
});

it('exporta solo lo de la organización indicada', function (): void {
    $other = Organization::create(['nombre' => 'Otra', 'color' => '#000000', 'activa' => true]);
    Project::create(['organization_id' => $other->id, 'nombre' => 'Ajeno', 'estado' => 'activo']);

    $names = collect(app(TaskSync::class)->export($this->org)['proyectos'])->pluck('nombre');

    expect($names->all())->toBe(['API']);
});

it('exporta solo lo modificado desde una fecha', function (): void {
    ($this->task)(['titulo' => 'Antigua']);
    Task::query()->update(['updated_at' => now()->subDays(10)]);
    Project::query()->update(['updated_at' => now()->subDays(10)]);
    ($this->task)(['titulo' => 'Reciente']);

    $projects = app(TaskSync::class)->export($this->org, since: now()->subDays(2))['proyectos'];

    expect($projects)->toHaveCount(1)
        ->and(collect($projects[0]['tareas'])->pluck('titulo')->all())->toBe(['Reciente']);

    Task::query()->update(['updated_at' => now()->subDays(10)]);

    expect(app(TaskSync::class)->export($this->org, since: now()->subDays(2))['proyectos'])->toBe([]);
});

it('respeta las tareas eliminadas aquí', function (): void {
    $task = ($this->task)(['titulo' => 'Borrada']);
    $payload = app(TaskSync::class)->export($this->org);
    $payload['proyectos'][0]['tareas'][0]['updated_at'] = ($this->later)(24);
    $task->delete();

    $result = app(TaskSync::class)->import($this->org, $payload);

    expect($result['tasks_created'] + $result['tasks_updated'])->toBe(0)
        ->and($result['skipped'])->toHaveCount(1)
        ->and(Task::count())->toBe(0);
});

it('importa un esperando a de varias líneas más largo que un texto corto', function (): void {
    $list = str_repeat("- Firma del contrato pendiente de revisión\n", 10);
    ($this->task)(['estado' => TaskStatus::Esperando, 'esperando_a' => $list]);
    $payload = app(TaskSync::class)->export($this->org);
    ($this->wipe)();

    $result = app(TaskSync::class)->import($this->org, $payload);

    expect($result['tasks_created'])->toBe(1)->and(Task::query()->sole()->esperando_a)->toBe($list);
});

it('omite las tareas no válidas sin perder las demás', function (): void {
    ($this->task)(['titulo' => 'Buena']);
    ($this->task)(['titulo' => 'Mala']);
    $payload = app(TaskSync::class)->export($this->org);
    $payload['proyectos'][0]['tareas'][1]['estado'] = 'inventado';
    ($this->wipe)();

    $result = app(TaskSync::class)->import($this->org, $payload);

    expect($result['tasks_created'])->toBe(1)->and($result['skipped'])->toHaveCount(1);
});

it('omite lo que trae campos con tipo o longitud no válidos, sin fallar ni perder lo demás', function (array $taskChanges, array $projectChanges): void {
    ($this->task)(['titulo' => 'Buena']);
    ($this->task)(['titulo' => 'Mala']);
    $payload = app(TaskSync::class)->export($this->org);
    $payload['proyectos'][0] = [...$payload['proyectos'][0], ...$projectChanges];
    $payload['proyectos'][0]['tareas'][1] = [...$payload['proyectos'][0]['tareas'][1], ...$taskChanges];
    ($this->wipe)();

    $result = app(TaskSync::class)->import($this->org, $payload);

    expect($result['skipped'])->not->toBeEmpty()
        ->and(Task::where('titulo', 'Mala')->exists())->toBeFalse()
        ->and(Task::count())->toBe($projectChanges === [] ? 1 : 0);
})->with([
    'título que no es texto' => [['titulo' => ['x']], []],
    'título demasiado largo' => [['titulo' => str_repeat('a', 256)], []],
    'descripción demasiado larga' => [['descripcion' => str_repeat('a', 20001)], []],
    'causa que no es texto' => [['causa' => ['x']], []],
    'estado que no es texto' => [['estado' => ['x']], []],
    'nombre de proyecto que no es texto' => [[], ['nombre' => ['x']]],
    'carpeta que no es texto' => [[], ['carpeta' => ['x']]],
]);

it('recorta a ahora las fechas de modificación futuras, para que no ganen siempre', function (): void {
    $this->travelTo(now()->subHour());
    $task = ($this->task)(['titulo' => 'Local']);
    $this->travelBack();
    $payload = app(TaskSync::class)->export($this->org);
    $payload['proyectos'][0]['tareas'][0]['titulo'] = 'Del archivo';
    $payload['proyectos'][0]['tareas'][0]['updated_at'] = now()->addYears(5)->utc()->format('Y-m-d\TH:i:s\Z');
    $payload['proyectos'][0]['updated_at'] = now()->addYears(5)->utc()->format('Y-m-d\TH:i:s\Z');

    app(TaskSync::class)->import($this->org, $payload);

    expect($task->fresh())->titulo->toBe('Del archivo')
        ->and($task->fresh()->updated_at->isFuture())->toBeFalse()
        ->and(Project::first()->updated_at->isFuture())->toBeFalse();
});

it('rechaza archivos que no son una exportación', function (string $content): void {
    app(TaskSync::class)->importJson($this->org, $content);
})->with(['no es json' => 'esto no es json', 'otro json' => '{"hola": 1}', 'versión futura' => '{"formato":"gestor-tareas","version":99,"proyectos":[]}'])
    ->throws(InvalidArgumentException::class);

describe('página', function (): void {
    beforeEach(function (): void {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('admin');
        Filament::setTenant($this->org);
    });

    it('aparece en el menú y se abre', function (): void {
        $this->get(SyncTasks::getUrl(tenant: $this->org))->assertOk()->assertSee('Sincronizar tareas')->assertSee('Exportar')->assertSee('Importar');
    });

    it('exporta un archivo descargable con los proyectos elegidos', function (): void {
        ($this->task)(['titulo' => 'Exportable']);

        Livewire::test(SyncTasks::class)
            ->callAction(TestAction::make('exportar')->schemaComponent('acciones', schema: 'content'), ['proyectos' => [$this->project->id], 'desde' => null])
            ->assertFileDownloaded(contentType: 'application/json');
    });

    it('importa un archivo en la organización activa y avisa del resultado', function (): void {
        ($this->task)(['titulo' => 'Viajera']);
        $json = app(TaskSync::class)->exportJson($this->org);
        ($this->wipe)();

        Livewire::test(SyncTasks::class)
            ->callAction(TestAction::make('importar')->schemaComponent('acciones', schema: 'content'), ['archivo' => UploadedFile::fake()->createWithContent('tareas.json', $json)])
            ->assertNotified('Importación terminada');

        expect(Task::where('titulo', 'Viajera')->exists())->toBeTrue();
    });

    it('iguala los códigos con los del archivo al activar la opción', function (): void {
        $task = ($this->task)();
        $json = app(TaskSync::class)->exportJson($this->org);
        Task::whereKey($task->id)->update(['numero' => 9]);
        $import = fn (bool $useFileCodes) => Livewire::test(SyncTasks::class)
            ->callAction(TestAction::make('importar')->schemaComponent('acciones', schema: 'content'), [
                'archivo' => UploadedFile::fake()->createWithContent('tareas.json', $json),
                'usar_codigos' => $useFileCodes,
            ]);

        $import(false)->assertNotified('Hay códigos que no coinciden');
        expect($task->fresh()->numero)->toBe(9);

        $import(true)->assertNotified('Importación terminada');
        expect($task->fresh()->numero)->toBe(1);
    });

    it('avisa de los proyectos que pertenecen a otra organización', function (): void {
        ($this->task)();
        $json = app(TaskSync::class)->exportJson($this->org);
        $active = Organization::create(['nombre' => 'Activa', 'color' => '#000000', 'activa' => true]);
        Filament::setTenant($active);

        Livewire::test(SyncTasks::class)
            ->callAction(TestAction::make('importar')->schemaComponent('acciones', schema: 'content'), ['archivo' => UploadedFile::fake()->createWithContent('tareas.json', $json)])
            ->assertNotified('Proyectos que pertenecen a otra organización');

        expect(Project::where('organization_id', $active->id)->exists())->toBeFalse();
    });

    it('avisa si el archivo no es válido', function (): void {
        Livewire::test(SyncTasks::class)
            ->callAction(TestAction::make('importar')->schemaComponent('acciones', schema: 'content'), ['archivo' => UploadedFile::fake()->createWithContent('malo.json', 'nada')])
            ->assertNotified('No se ha importado el archivo');
    });
});
