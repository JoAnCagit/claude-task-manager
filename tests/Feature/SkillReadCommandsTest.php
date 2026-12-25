<?php

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'codigo' => 'TIE', 'nombre' => 'Tienda online', 'carpeta' => 'tienda', 'estado' => 'activo']);

    $this->make = fn (array $attributes = []): Task => Task::create([
        'organization_id' => $this->org->id,
        'project_id' => $this->project->id,
        'titulo' => 'Optimizar búsqueda',
        ...$attributes,
    ]);

    $this->json = function (string $command, array $arguments = []): array {
        expect(Artisan::call($command, $arguments))->toBe(0);

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['data'];
    };
});

it('tasks:list filtra por carpeta, proyecto, texto y estado', function (array $options, array $titles): void {
    ($this->make)(['titulo' => 'Baja', 'prioridad' => 'baja']);
    ($this->make)(['titulo' => 'Alta', 'prioridad' => 'alta', 'descripcion' => 'Informe mensual']);
    ($this->make)(['titulo' => 'Hecha', 'estado' => 'resuelta']);
    $blog = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Blog', 'carpeta' => 'blog', 'estado' => 'activo']);
    ($this->make)(['titulo' => 'Del blog', 'project_id' => $blog->id]);

    expect(array_column(($this->json)('tasks:list', $options), 'titulo'))->toBe($titles);
})->with([
    'todas las abiertas' => [[], ['Del blog', 'Alta', 'Baja']],
    'proyecto vacío, como lo envía la skill' => [['--proyecto' => ''], ['Del blog', 'Alta', 'Baja']],
    'carpeta' => [['--carpeta' => 'tienda'], ['Alta', 'Baja']],
    'proyecto con cerradas' => [['--proyecto' => 'tie', '--todas' => true], ['Baja', 'Alta', 'Hecha']],
    'texto' => [['--buscar' => 'informe', '--todas' => true], ['Alta']],
]);

it('tasks:list termina con 3 y SIN_PROYECTO si ningún proyecto tiene la carpeta', function (): void {
    $this->artisan('tasks:list', ['--carpeta' => 'otra'])
        ->expectsOutputToContain('SIN_PROYECTO')
        ->assertExitCode(3);
});

it('tasks:list falla si el proyecto no existe', function (): void {
    $this->artisan('tasks:list', ['--proyecto' => 'Nada'])->expectsOutputToContain('No existe el proyecto')->assertExitCode(1);
});

it('tasks:show muestra el detalle sin alterar los textos y la ruta de las capturas', function (): void {
    ($this->make)(['descripcion' => 'Está mal <info>el texto</info>', 'imagenes' => ['capturas/uno.png']]);

    expect(Artisan::call('tasks:show', ['tarea' => 'tie-1']))->toBe(0)
        ->and(Artisan::output())->toContain('"codigo": "TIE-1"')
        ->toContain('Está mal <info>el texto</info>')
        ->toContain('captura: '.str_replace('\\', '/', Storage::disk('public')->path('capturas/uno.png')));
});

it('tasks:show falla si la tarea no existe', function (): void {
    $this->artisan('tasks:show', ['tarea' => 'TIE-99'])->expectsOutputToContain('No existe la tarea')->assertFailed();
});

it('projects:list da los proyectos con sus tareas abiertas', function (): void {
    ($this->make)();
    ($this->make)(['estado' => 'resuelta']);

    expect(($this->json)('projects:list'))->toHaveCount(1)
        ->{0}->toMatchArray(['codigo' => 'TIE', 'carpeta' => 'tienda', 'tareas_abiertas' => 1]);
});

it('projects:assign-folder guarda solo el nombre de la carpeta', function (): void {
    ($this->json)('projects:assign-folder', ['proyecto' => 'TIE', 'carpeta' => 'D:\\proyectos\\nueva']);

    expect($this->project->refresh()->carpeta)->toBe('nueva');
});

it('projects:assign-folder rechaza datos no válidos sin cambiar nada', function (string $project, string $folder): void {
    $this->artisan('projects:assign-folder', ['proyecto' => $project, 'carpeta' => $folder])->assertFailed();

    expect($this->project->refresh()->carpeta)->toBe('tienda');
})->with(['proyecto inexistente' => ['Nada', 'nueva'], 'carpeta vacía' => ['TIE', '/']]);

it('no muestra proyectos ni tareas de organizaciones inactivas', function (): void {
    ($this->make)();
    $this->org->update(['activa' => false]);

    expect(($this->json)('projects:list'))->toBe([])->and(($this->json)('tasks:list'))->toBe([]);
    $this->artisan('tasks:show', ['tarea' => 'TIE-1'])->assertFailed();
});
