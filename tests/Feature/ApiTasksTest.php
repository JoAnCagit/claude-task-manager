<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'codigo' => 'TIE', 'nombre' => 'Tienda online', 'carpeta' => 'tienda', 'estado' => 'activo']);
    $this->withToken(ApiToken::issue(User::factory()->create(), 'Portátil'));

    $this->make = fn (array $attributes = [], ?Project $project = null): Task => Task::create([
        'organization_id' => ($project ?? $this->project)->organization_id,
        'project_id' => ($project ?? $this->project)->id,
        'titulo' => 'Optimizar búsqueda',
        ...$attributes,
    ]);

    $this->hiddenProject = function (): Project {
        $inactive = Organization::create(['nombre' => 'Org cerrada', 'color' => '#16A34A', 'activa' => false]);

        return Project::create(['organization_id' => $inactive->id, 'codigo' => 'OCU', 'nombre' => 'Oculto', 'carpeta' => 'oculto', 'estado' => 'activo']);
    };
});

it('lista las tareas abiertas de la carpeta del repositorio, las más urgentes primero', function (): void {
    ($this->make)(['titulo' => 'Baja', 'prioridad' => 'baja']);
    ($this->make)(['titulo' => 'Alta', 'prioridad' => 'alta']);
    ($this->make)(['titulo' => 'Vencida', 'prioridad' => 'baja', 'fecha_limite' => now()->subDay()]);
    ($this->make)(['titulo' => 'Hecha', 'estado' => 'resuelta']);
    $other = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Blog', 'carpeta' => 'blog', 'estado' => 'activo']);
    ($this->make)(['titulo' => 'De otro proyecto'], $other);

    $response = $this->getJson('/api/v1/tareas?carpeta=tienda')->assertOk();

    expect($response->json('data.*.titulo'))->toBe(['Vencida', 'Alta', 'Baja'])
        ->and($response->json('data.0'))->toMatchArray(['codigo' => 'TIE-3', 'proyecto' => 'Tienda online', 'vencida' => true]);
});

it('avisa con 404 y SIN_PROYECTO si ningún proyecto tiene la carpeta', function (): void {
    $this->getJson('/api/v1/tareas?carpeta=otra')
        ->assertNotFound()
        ->assertJsonPath('message', 'SIN_PROYECTO: ningún proyecto tiene la carpeta «otra».');
});

it('con estado=todas incluye las cerradas con su solución', function (): void {
    ($this->make)(['titulo' => 'Abierta']);
    ($this->make)(['titulo' => 'Hecha'])->resolve('Índice nuevo');

    $response = $this->getJson('/api/v1/tareas?proyecto=tie&estado=todas')->assertOk();

    expect($response->json('data.*.titulo'))->toBe(['Abierta', 'Hecha'])
        ->and($response->json('data.1.solucion'))->toBe('Índice nuevo');
});

it('busca en el título y en la descripción', function (): void {
    ($this->make)(['titulo' => 'Exportar informe']);
    ($this->make)(['titulo' => 'Otra', 'descripcion' => 'Afecta al informe mensual']);
    ($this->make)(['titulo' => 'Sin relación']);

    expect($this->getJson('/api/v1/tareas?buscar=informe&estado=todas')->json('data.*.codigo'))->toBe(['TIE-1', 'TIE-2']);
});

it('muestra el detalle de una tarea por su código, sin escapar tildes', function (): void {
    ($this->make)(['descripcion' => "Está muy lenta.\nMirar los índices."]);

    $response = $this->getJson('/api/v1/tareas/tie-1')
        ->assertOk()
        ->assertJsonPath('data.codigo', 'TIE-1')
        ->assertJsonPath('data.descripcion', "Está muy lenta.\nMirar los índices.")
        ->assertJsonPath('data.total_capturas', 0);

    expect($response->getContent())->toContain('Está muy lenta');
});

it('marca la tarea como resuelta y guarda la solución y la causa', function (): void {
    $task = ($this->make)(['descripcion' => 'Está muy lenta.']);

    $this->putJson('/api/v1/tareas/TIE-1/resolucion', ['solucion' => 'Índice FULLTEXT', 'causa' => 'LIKE sin índice'])
        ->assertOk()
        ->assertJsonPath('data.estado', 'resuelta');

    expect($task->refresh())
        ->estado->toBe(TaskStatus::Resuelta)
        ->resuelta_en->not->toBeNull()
        ->solucion->toBe('Índice FULLTEXT')
        ->causa->toBe('LIKE sin índice')
        ->descripcion->toBe('Está muy lenta.');
});

it('responde 409 si otra persona ya la resolvió y conserva su solución', function (): void {
    $task = ($this->make)();
    $task->resolve('La de Ana');

    $this->putJson('/api/v1/tareas/TIE-1/resolucion', ['solucion' => 'La de Luis'])
        ->assertConflict()
        ->assertJsonPath('message', 'La tarea TIE-1 ya está «Resuelta».');

    expect($task->refresh()->solucion)->toBe('La de Ana');
});

it('no resuelve sin explicar la solución', function (): void {
    $task = ($this->make)();

    $this->putJson('/api/v1/tareas/TIE-1/resolucion', ['solucion' => '  '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['solucion' => 'solución']);

    expect($task->refresh()->estado)->toBe(TaskStatus::Pendiente);
});

it('crea una tarea con las opciones indicadas', function (): void {
    $this->postJson('/api/v1/tareas', [
        'proyecto' => 'tienda online', 'titulo' => 'Recibir logo', 'tipo' => 'mantenimiento', 'prioridad' => 'alta',
        'estado' => 'esperando', 'esperando_a' => 'Cliente', 'limite' => '2026-12-31 18:00', 'descripcion' => 'Origen: reunión',
    ])->assertCreated()->assertJsonPath('data.codigo', 'TIE-1');

    expect(Task::query()->sole())
        ->organization_id->toBe($this->org->id)
        ->tipo->toBe(TaskType::Mantenimiento)
        ->prioridad->toBe(TaskPriority::Alta)
        ->estado->toBe(TaskStatus::Esperando)
        ->esperando_a->toBe('Cliente')
        ->descripcion->toBe('Origen: reunión')
        ->and(Task::query()->sole()->fecha_limite->format('Y-m-d H:i'))->toBe('2026-12-31 18:00');
});

it('acepta en esperando a una lista de varias líneas más larga que un texto corto', function (): void {
    $list = collect(range(1, 12))->map(fn (int $n): string => "- Documento número {$n} firmado por el cliente")->implode("\n");

    $this->postJson('/api/v1/tareas', ['proyecto' => 'TIE', 'titulo' => 'Alta', 'estado' => 'esperando', 'esperando_a' => $list])
        ->assertCreated();

    expect(mb_strlen($list))->toBeGreaterThan(255)
        ->and(Task::query()->sole()->esperando_a)->toBe($list);
});

it('al simular no crea nada', function (): void {
    $this->postJson('/api/v1/tareas', ['proyecto' => 'TIE', 'titulo' => 'Prueba', 'simular' => '1'])
        ->assertOk()
        ->assertJsonPath('message', '[simulación] Se crearía «Prueba» en Tienda online (Funcionalidad nueva, prioridad Normal, Pendiente).');

    expect(Task::query()->count())->toBe(0);
});

it('rechaza datos no válidos al crear', function (array $data, string $field, string $message): void {
    $this->postJson('/api/v1/tareas', ['proyecto' => 'TIE', 'titulo' => 'Prueba', ...$data])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field => $message]);

    expect(Task::query()->count())->toBe(0);
})->with([
    'proyecto inexistente' => [['proyecto' => 'Nada'], 'proyecto', 'No existe el proyecto «Nada».'],
    'tipo desconocido' => [['tipo' => 'otro'], 'tipo', 'Tipo no válido. Usa: funcionalidad'],
    'prioridad desconocida' => [['prioridad' => 'urgente'], 'prioridad', 'Prioridad no válida. Usa: baja'],
    'estado desconocido' => [['estado' => 'hecha'], 'estado', 'Estado no válido. Usa: pendiente'],
    'esperando sin decir a quién' => [['estado' => 'esperando'], 'esperando_a', 'hay que indicar --esperando-a'],
]);

it('lista los proyectos con su carpeta y sus tareas abiertas', function (): void {
    ($this->make)();
    ($this->make)(['estado' => 'resuelta']);

    $this->getJson('/api/v1/proyectos')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.codigo', 'TIE')
        ->assertJsonPath('data.0.carpeta', 'tienda')
        ->assertJsonPath('data.0.tareas_abiertas', 1);
});

it('asigna la carpeta a un proyecto, quedándose solo con su nombre', function (): void {
    $this->putJson('/api/v1/proyectos/carpeta', ['proyecto' => 'TIE', 'carpeta' => '/home/ana/shop/'])
        ->assertOk()->assertJsonPath('data.carpeta', 'shop');

    expect($this->project->refresh()->carpeta)->toBe('shop');
});

it('descarga las capturas de la tarea y responde 404 si no existen', function (): void {
    Storage::fake('public');
    $path = UploadedFile::fake()->image('captura.png')->store('tareas', 'public');
    ($this->make)(['imagenes' => [$path]]);

    $this->get('/api/v1/tareas/TIE-1/capturas/1')->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->getJson('/api/v1/tareas/TIE-1/capturas/2')->assertNotFound();
});

it('no deja ver ni cambiar lo de una organización inactiva', function (): void {
    $project = ($this->hiddenProject)();
    $task = ($this->make)([], $project);

    $this->getJson('/api/v1/tareas')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/tareas?carpeta=oculto')->assertNotFound();
    $this->getJson('/api/v1/tareas/OCU-1')->assertNotFound()->assertJsonPath('message', 'No existe la tarea OCU-1.');
    $this->getJson("/api/v1/tareas/{$task->id}")->assertNotFound();
    $this->putJson('/api/v1/tareas/OCU-1/resolucion', ['solucion' => 'x'])->assertNotFound();
    $this->postJson('/api/v1/tareas', ['proyecto' => 'OCU', 'titulo' => 'x'])->assertUnprocessable();
    $this->putJson('/api/v1/proyectos/carpeta', ['proyecto' => 'OCU', 'carpeta' => 'x'])->assertUnprocessable();

    expect($task->refresh()->estado)->toBe(TaskStatus::Pendiente)
        ->and($project->refresh()->carpeta)->toBe('oculto');
});

it('no deja ver las tareas de un proyecto eliminado', function (): void {
    ($this->make)();
    $this->project->delete();

    $this->getJson('/api/v1/tareas')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/tareas/TIE-1')->assertNotFound();
});
