<?php

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Services\LocalDateTimeFormatter;
use App\Services\TaskSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Bogotá: UTC-5 todo el año. A las 22:00 del día 25, en UTC ya es 26.
    config(['app.timezone' => 'America/Bogota']);
    $this->previousTimezone = date_default_timezone_get();
    date_default_timezone_set('America/Bogota');
    $this->travelTo(Carbon::parse('2026-12-25 22:00', 'America/Bogota'));

    $this->org = Organization::create(['nombre' => 'Equipo', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'API', 'estado' => 'activo']);
    $this->make = fn (array $attributes = []): Task => Task::create([
        'organization_id' => $this->org->id, 'project_id' => $this->project->id, 'titulo' => 'Tarea', ...$attributes,
    ]);
});

afterEach(fn () => date_default_timezone_set($this->previousTimezone));

it('la tarea vence al terminar su día, no antes', function (): void {
    $task = ($this->make)(['fecha_limite' => '2026-12-25']);

    expect($task->isOverdue())->toBeFalse()
        ->and(Task::overdue()->count())->toBe(0)
        ->and(Task::dueBetween(now(), now()->addDay()->startOfDay())->count())->toBe(1);

    $this->travelTo(Carbon::parse('2026-12-26 00:00', 'America/Bogota'));

    expect($task->isOverdue())->toBeTrue()->and(Task::overdue()->count())->toBe(1);
});

it('guarda el día local aunque se asigne un instante', function (): void {
    $task = ($this->make)(['estado' => TaskStatus::Esperando, 'esperando_a' => 'Ana', 'fecha_limite' => now()->utc()]);

    expect($task->getRawOriginal('fecha_limite'))->toBe('2026-12-25')
        ->and($task->getRawOriginal('esperando_desde'))->toBe('2026-12-25');
});

it('al serializar la tarea, como hacen los formularios, conserva el día', function (): void {
    config(['app.timezone' => 'Asia/Tokyo']);
    $task = ($this->make)(['fecha_limite' => '2026-12-31']);

    expect($task->fresh()->attributesToArray()['fecha_limite'])->toBe('2026-12-31');
});

it('cuenta los días de espera por días completos del calendario', function (): void {
    config(['tasks.waiting_alert_after_days' => 3]);
    ($this->make)(['titulo' => 'Tres', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Ana', 'esperando_desde' => '2026-12-22']);
    ($this->make)(['titulo' => 'Dos', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Ana', 'esperando_desde' => '2026-12-23']);

    expect(Task::waitingTooLong()->pluck('titulo')->all())->toBe(['Tres']);
});

it('expresa la fecha límite en días respecto a hoy', function (string $date, string $expected): void {
    expect(app(LocalDateTimeFormatter::class)->relativeDay(Carbon::parse($date)))->toBe($expected);
})->with([
    ['2026-12-25', 'hoy'], ['2026-12-26', 'mañana'], ['2026-12-24', 'ayer'],
    ['2026-12-28', 'en 3 días'], ['2026-12-22', 'hace 3 días'],
]);

it('la sincronización conserva los días, también entre zonas horarias', function (): void {
    ($this->make)([
        'estado' => TaskStatus::Esperando, 'esperando_a' => 'Ana',
        'fecha_inicio' => '2026-12-10', 'fecha_limite' => '2026-12-31', 'esperando_desde' => '2026-12-20',
    ]);
    $json = app(TaskSync::class)->exportJson($this->org);
    Task::query()->forceDelete();
    config(['app.timezone' => 'Asia/Tokyo']);

    app(TaskSync::class)->importJson($this->org, $json);

    expect(Task::sole())
        ->fecha_inicio->format('Y-m-d')->toBe('2026-12-10')
        ->fecha_limite->format('Y-m-d')->toBe('2026-12-31')
        ->esperando_desde->format('Y-m-d')->toBe('2026-12-20');
});

it('importa los instantes de los archivos de la versión anterior como el día local', function (): void {
    ($this->make)();
    $payload = app(TaskSync::class)->export($this->org);
    $payload['version'] = 1;
    $payload['proyectos'][0]['tareas'][0]['fecha_limite'] = '2027-01-01T04:59:59Z';
    Task::query()->forceDelete();

    app(TaskSync::class)->import($this->org, $payload);

    expect(Task::sole()->getRawOriginal('fecha_limite'))->toBe('2026-12-31');
});

it('la migración convierte los instantes guardados al día local sin tocar updated_at', function (): void {
    $task = ($this->make)();
    $migration = require database_path('migrations/2026_12_25_120000_change_fecha_limite_and_esperando_desde_to_date_in_tasks_table.php');
    $migration->down();
    DB::table('tasks')->update(['fecha_limite' => '2026-12-17 04:59:59', 'esperando_desde' => '2026-12-10 01:00:00', 'updated_at' => '2026-12-11 10:00:00']);

    $migration->up();

    expect((array) DB::table('tasks')->find($task->id))->toMatchArray([
        'fecha_limite' => '2026-12-16', 'esperando_desde' => '2026-12-09', 'updated_at' => '2026-12-11 10:00:00',
    ]);

    $migration->down();

    expect(DB::table('tasks')->value('fecha_limite'))->toBe('2026-12-17 04:59:59');
});
