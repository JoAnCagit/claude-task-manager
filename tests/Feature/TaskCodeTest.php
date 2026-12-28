<?php

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Services\TaskSync;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
use Illuminate\Database\QueryException;

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org', 'color' => '#2563EB', 'activa' => true]);
});

function makeProject(Organization $org, string $nombre, ?string $codigo = null): Project
{
    return Project::create(['organization_id' => $org->id, 'nombre' => $nombre, 'estado' => 'activo', 'codigo' => $codigo]);
}

function makeTask(Project $project, string $titulo = 'Tarea'): Task
{
    return Task::create(['organization_id' => $project->organization_id, 'project_id' => $project->id, 'titulo' => $titulo]);
}

it('propone el código del proyecto a partir de su nombre y evita repetidos', function (): void {
    expect(makeProject($this->org, 'Gestor de tareas')->codigo)->toBe('GES')
        ->and(makeProject($this->org, 'Gestión contable')->codigo)->toBe('GES2')
        ->and(makeProject($this->org, 'Á')->codigo)->toBe('PRY');
});

it('respeta el código indicado', function (): void {
    expect(makeProject($this->org, 'Tienda online', 'TIE')->codigo)->toBe('TIE');
});

it('numera las tareas de cada proyecto por separado y no reutiliza números', function (): void {
    $a = makeProject($this->org, 'Alfa');
    $b = makeProject($this->org, 'Beta');

    $first = makeTask($a);
    $second = makeTask($a);
    makeTask($b);
    $second->delete();
    $third = makeTask($a);

    expect($first->codigo)->toBe('ALF-1')
        ->and($third->codigo)->toBe('ALF-3')
        ->and(Task::where('project_id', $b->id)->first()->codigo)->toBe('BET-1');
});

it('encuentra una tarea por su código sin distinguir mayúsculas, o por id', function (): void {
    $task = makeTask(makeProject($this->org, 'Alfa'));

    expect(Task::findByReference('alf-1')?->is($task))->toBeTrue()
        ->and(Task::findByReference((string) $task->id)?->is($task))->toBeTrue()
        ->and(Task::findByReference('ALF-9'))->toBeNull()
        ->and(Task::findByReference('basura'))->toBeNull();
});

it('resuelve una tarea indicando su código', function (): void {
    $task = makeTask(makeProject($this->org, 'Alfa'));

    $this->artisan('tasks:resolve', ['tarea' => 'ALF-1', 'solucion' => 'Hecho.'])->assertSuccessful();

    expect($task->fresh()->estado->value)->toBe('resuelta');
});

it('crea tareas con el comando indicando el proyecto por su código', function (): void {
    makeProject($this->org, 'Alfa');

    $this->artisan('tasks:create', ['proyecto' => 'alf', 'titulo' => 'Nueva'])
        ->expectsOutputToContain('ALF-1')
        ->assertSuccessful();
});

it('exige un código único y válido para el proyecto en la base de datos', function (): void {
    makeProject($this->org, 'Alfa', 'ALF');

    expect(fn () => makeProject($this->org, 'Otro', 'ALF'))->toThrow(QueryException::class);
});

it('crear tareas no modifica la fecha de actualización del proyecto', function (): void {
    $project = makeProject($this->org, 'Alfa');
    Project::query()->update(['updated_at' => now()->subDays(10)]);
    $before = $project->fresh()->updated_at;

    makeTask($project);

    expect($project->fresh()->updated_at->equalTo($before))->toBeTrue();
});

it('al importar propone otro código de proyecto si el del archivo está tomado y conserva el número de las tareas', function (): void {
    $origin = makeProject($this->org, 'Alfa');
    makeTask($origin, 'Uno');
    makeTask($origin, 'Dos');
    $payload = app(TaskSync::class)->export($this->org);

    // Simula otra instalación: allí el proyecto de origen no existe.
    $origin->tasks()->forceDelete();
    $origin->forceDelete();

    $other = Organization::create(['nombre' => 'Destino', 'color' => '#059669', 'activa' => true]);
    $local = makeProject($other, 'Zeta', 'ALF');
    makeTask($local, 'Local');

    app(TaskSync::class)->import($other, $payload);

    $imported = Project::where('nombre', 'Alfa')->where('organization_id', $other->id)->firstOrFail();
    $codes = $imported->tasks()->orderBy('numero')->get()->map->codigo->all();

    expect($imported->codigo)->toBe('ALF2')
        ->and($codes)->toBe(["{$imported->codigo}-1", "{$imported->codigo}-2"]);
});

it('guarda el código del proyecto en mayúsculas', function (): void {
    $project = makeProject($this->org, 'Alfa', '  ges1 ');

    expect($project->codigo)->toBe('GES1')
        ->and(Project::value('codigo'))->toBe('GES1');

    $project->update(['codigo' => 'xy']);

    expect($project->fresh()->codigo)->toBe('XY');
});

it('admite códigos de hasta 6 caracteres', function (): void {
    expect(preg_match(Project::CODE_PATTERN, 'ABCDEF'))->toBe(1)
        ->and(preg_match(Project::CODE_PATTERN, 'ABCDEFG'))->toBe(0)
        ->and(makeProject($this->org, 'Largo', 'ABC123')->codigo)->toBe('ABC123');
});

describe('códigos al sincronizar', function (): void {
    beforeEach(function (): void {
        $this->sync = app(TaskSync::class);
        $this->project = makeProject($this->org, 'Alfa');
        makeTask($this->project, 'Uno');
        makeTask($this->project, 'Borrada')->delete();
        makeTask($this->project, 'Tres');
        makeTask($this->project, 'Cuatro');
        $this->payload = $this->sync->export($this->org);

        $this->codes = fn (): array => Task::query()->orderBy('titulo')->get()->mapWithKeys(fn (Task $task): array => [$task->titulo => $task->codigo])->all();
        $this->wipe = function (): void {
            Task::withTrashed()->forceDelete();
            Project::withTrashed()->forceDelete();
        };
    });

    it('conserva los códigos aunque en el origen haya tareas borradas y sigue numerando después del más alto', function (): void {
        ($this->wipe)();

        $result = $this->sync->import($this->org, $this->payload);

        expect(($this->codes)())->toBe(['Cuatro' => 'ALF-4', 'Tres' => 'ALF-3', 'Uno' => 'ALF-1'])
            ->and($result['codes_different'])->toBe(0)
            ->and(makeTask(Project::sole(), 'Nueva')->codigo)->toBe('ALF-5');
    });

    it('da el siguiente número libre a la tarea nueva cuyo número ya está tomado y avisa', function (): void {
        ($this->wipe)();
        makeTask(makeProject($this->org, 'Alfa'), 'Local');

        $result = $this->sync->import($this->org, $this->payload);

        expect(($this->codes)())->toBe(['Cuatro' => 'ALF-4', 'Local' => 'ALF-1', 'Tres' => 'ALF-3', 'Uno' => 'ALF-5'])
            ->and($result['codes_different'])->toBe(1);
    });

    it('solo cambia los códigos existentes por los del archivo si se pide', function (): void {
        // Así quedaba al importar antes: numeradas de corrido, más una tarea creada aquí.
        Task::onlyTrashed()->forceDelete();
        Task::where('titulo', 'Tres')->update(['numero' => 2]);
        Task::where('titulo', 'Cuatro')->update(['numero' => 3]);
        $local = makeTask($this->project, 'Local');
        Task::whereKey($local->id)->update(['numero' => 4]);
        $this->project->update(['codigo' => 'OTRO']);
        $updatedAt = Task::where('titulo', 'Tres')->sole()->getRawOriginal('updated_at');
        $this->travel(2)->hours();

        $result = $this->sync->import($this->org, $this->payload);

        expect($result)->toMatchArray(['codes_changed' => 0, 'codes_different' => 3])
            ->and(($this->codes)()['Tres'])->toBe('OTRO-2');

        $result = $this->sync->import($this->org, $this->payload, useFileCodes: true);

        expect($result)->toMatchArray(['codes_changed' => 3, 'codes_different' => 0])
            ->and(($this->codes)())->toBe(['Cuatro' => 'ALF-4', 'Local' => 'ALF-6', 'Tres' => 'ALF-3', 'Uno' => 'ALF-1'])
            ->and(Task::where('titulo', 'Tres')->sole()->getRawOriginal('updated_at'))->toBe($updatedAt);
    });

    it('numera por su cuenta las tareas cuyo código falta, se repite o no es válido', function (mixed $code): void {
        ($this->wipe)();
        $this->payload['proyectos'][0]['tareas'][1]['codigo'] = $code;

        $this->sync->import($this->org, $this->payload);

        expect(($this->codes)())->toBe(['Cuatro' => 'ALF-4', 'Tres' => 'ALF-5', 'Uno' => 'ALF-1']);
    })->with(['falta' => null, 'repetido' => 'ALF-1', 'no es texto' => [['x']], 'desmedido' => 'ALF-99999999999']);
});
