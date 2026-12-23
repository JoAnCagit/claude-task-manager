<?php

namespace App\Notifications;

use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Organization;
use App\Models\Task;
use App\Services\LocalDateTimeFormatter;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Base de los avisos: un aviso siempre pertenece a una sola organización.
 * Los canales salen de config('tasks.notification_channels').
 *
 * @param  array<string, Collection<int, Task>>  $sections
 */
abstract class TaskNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Tareas que se listan por apartado en la campanita; el resto se resume en «y N más». */
    protected const DATABASE_TASKS_PER_SECTION = 5;

    public function __construct(public Organization $organization, public array $sections) {}

    abstract protected function subject(): string;

    /** @return array<string, string> */
    abstract protected function sectionTitles(): array;

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return array_values(config('tasks.notification_channels', ['mail', 'database']));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->subject())
            ->greeting("Hola, {$notifiable->name}")
            ->line("Organización: {$this->organization->nombre}");

        foreach ($this->sections as $key => $tasks) {
            if ($tasks->isEmpty()) {
                continue;
            }

            $mail->line("**{$this->sectionTitles()[$key]}** ({$tasks->count()})");

            foreach ($tasks as $task) {
                $mail->line('- '.$this->describe($task));
            }
        }

        return $mail->action('Abrir el panel', Filament::getPanel('admin')->getUrl($this->organization) ?? url('/admin'));
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $body = collect($this->sections)
            ->filter(fn (Collection $tasks): bool => $tasks->isNotEmpty())
            ->map(fn (Collection $tasks, string $key): string => $this->databaseSection($this->sectionTitles()[$key], $tasks))
            ->implode('<br><br>');

        return FilamentNotification::make()
            ->title($this->subject())
            ->body($body)
            ->warning()
            ->actions([$this->databaseAction()])
            ->getDatabaseMessage();
    }

    /** Botón de la campanita: abre la tarea si el aviso trae solo una, o la lista si trae varias. */
    protected function databaseAction(): Action
    {
        $tasks = collect($this->sections)->collapse()->unique(fn (Task $task): int => $task->getKey());

        if ($tasks->count() === 1) {
            return Action::make('verTarea')
                ->label('Ver tarea')
                ->button()
                ->url($this->taskUrl($tasks->first()))
                ->markAsRead();
        }

        return Action::make('verTareas')
            ->label('Ver tareas')
            ->button()
            ->url($this->tasksUrl())
            ->markAsRead();
    }

    /** Lista de tareas de la organización; cada aviso puede abrirla con sus filtros. */
    protected function tasksUrl(): string
    {
        return TaskResource::getUrl('index', isAbsolute: false, panel: 'admin', tenant: $this->organization);
    }

    /**
     * Un apartado de la campanita: su título y cada tarea enlazada a su detalle.
     * Los textos de las tareas se escapan porque el cuerpo se pinta como HTML.
     *
     * @param  Collection<int, Task>  $tasks
     */
    protected function databaseSection(string $title, Collection $tasks): string
    {
        $lines = $tasks->take(self::DATABASE_TASKS_PER_SECTION)
            ->map(fn (Task $task): string => '• <a href="'.e($this->taskUrl($task)).'" style="text-decoration: underline">'.e("{$task->codigo} ".$this->describe($task)).'</a>');

        $remaining = $tasks->count() - $lines->count();

        if ($remaining > 0) {
            $lines->push("y {$remaining} más");
        }

        return '<strong>'.e($title)." ({$tasks->count()})</strong><br>".$lines->implode('<br>');
    }

    protected function taskUrl(Task $task): string
    {
        return TaskResource::getUrl(
            'index',
            ['tableAction' => 'view', 'tableActionRecord' => $task->getKey()],
            isAbsolute: false,
            panel: 'admin',
            tenant: $this->organization,
        );
    }

    protected function describe(Task $task): string
    {
        $parts = ["{$task->titulo} ({$task->project->nombre})"];

        if ($task->fecha_limite) {
            $parts[] = app(LocalDateTimeFormatter::class)->format($task->fecha_limite);
        }

        if ($task->esperando_a) {
            $parts[] = "esperando a {$task->waitingForSummary()} ({$task->waitingDays()} d)";
        }

        return implode(' · ', $parts);
    }
}
