<?php

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\DailyDigestNotification;
use App\Notifications\TaskOverdueNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->org = Organization::create(['nombre' => 'Org A', 'color' => '#16A34A', 'activa' => true]);
    $this->project = Project::create(['organization_id' => $this->org->id, 'nombre' => 'Proyecto A', 'estado' => 'activo']);
    $this->make = fn (array $a = []) => Task::create($a + [
        'organization_id' => $this->org->id, 'project_id' => $this->project->id, 'titulo' => 'Tarea',
    ]);
});

it('el resumen diario incluye atrasadas, vencen hoy y esperando desde hace tiempo', function (): void {
    Notification::fake();
    ($this->make)(['titulo' => 'Atrasada', 'fecha_limite' => now()->subDay()]);
    ($this->make)(['titulo' => 'Esperando', 'estado' => TaskStatus::Esperando, 'esperando_a' => 'Luis', 'esperando_desde' => now()->subDays(4)]);

    $this->artisan('tasks:send-digest')->assertSuccessful();

    Notification::assertSentTo($this->user, DailyDigestNotification::class, fn ($n) => $n->sections['atrasadas']->pluck('titulo')->all() === ['Atrasada']
        && $n->sections['esperando']->pluck('titulo')->all() === ['Esperando']);
});

it('no envía resumen si no hay nada que avisar ni con --dry-run', function (): void {
    Notification::fake();
    ($this->make)(['fecha_limite' => now()->addDays(30)]);

    $this->artisan('tasks:send-digest')->assertSuccessful();
    Notification::assertNothingSent();

    ($this->make)(['fecha_limite' => now()->subDay()]);
    $this->artisan('tasks:send-digest', ['--dry-run' => true])->assertSuccessful();
    Notification::assertNothingSent();
});

it('avisa una sola vez de una tarea vencida y otra vez si cambia la fecha', function (): void {
    Notification::fake();
    $task = ($this->make)(['fecha_limite' => now()->subHour()]);

    $this->artisan('tasks:notify-overdue')->assertSuccessful();
    $this->artisan('tasks:notify-overdue')->assertSuccessful();
    Notification::assertSentToTimes($this->user, TaskOverdueNotification::class, 1);

    $task->update(['fecha_limite' => now()->subMinutes(10)]);
    $this->artisan('tasks:notify-overdue')->assertSuccessful();
    Notification::assertSentToTimes($this->user, TaskOverdueNotification::class, 2);
});

it('la campanita nombra cada tarea vencida con un enlace a su detalle', function (): void {
    $task = ($this->make)(['titulo' => 'Renovar <script>alert(1)</script> dominio', 'fecha_limite' => now()->subHour()]);

    $body = (new TaskOverdueNotification($this->org, ['vencidas' => collect([$task->load('project')])]))
        ->toDatabase($this->user)['body'];

    expect($body)
        ->toContain("{$task->codigo} Renovar &lt;script&gt;alert(1)&lt;/script&gt; dominio (Proyecto A)")
        ->toContain("/organizacion/{$this->org->id}/")
        ->toContain("tableActionRecord={$task->id}")
        ->not->toContain('<script>');
});

it('la campanita lista cinco tareas por apartado y resume el resto', function (): void {
    $tasks = collect(range(1, 7))->map(fn (int $n) => ($this->make)(['titulo' => "Tarea {$n}", 'fecha_limite' => now()->subHour()])->load('project'));

    $body = (new TaskOverdueNotification($this->org, ['vencidas' => $tasks]))->toDatabase($this->user)['body'];

    expect($body)
        ->toContain('Pasaron a vencidas (7)')
        ->toContain('Tarea 5')
        ->not->toContain('Tarea 6')
        ->toContain('y 2 más');
});

it('el botón de la campanita abre la tarea cuando el aviso trae solo una', function (): void {
    $task = ($this->make)(['fecha_limite' => now()->subHour()])->load('project');

    $action = (new TaskOverdueNotification($this->org, ['vencidas' => collect([$task])]))
        ->toDatabase($this->user)['actions'][0];

    expect($action['label'])->toBe('Ver tarea')
        ->and($action['url'])->toBe("/admin/organizacion/{$this->org->id}/tasks?tableAction=view&tableActionRecord={$task->id}");
});

it('el botón de la campanita abre la lista de vencidas cuando el aviso trae varias', function (): void {
    $tasks = collect([
        ($this->make)(['fecha_limite' => now()->subHour()])->load('project'),
        ($this->make)(['fecha_limite' => now()->subHours(2)])->load('project'),
    ]);

    $action = (new TaskOverdueNotification($this->org, ['vencidas' => $tasks]))
        ->toDatabase($this->user)['actions'][0];

    expect($action['label'])->toBe('Ver tareas')
        ->and(urldecode($action['url']))->toBe("/admin/organizacion/{$this->org->id}/tasks?filters[vencidas][isActive]=1");
});
