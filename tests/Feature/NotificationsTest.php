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
