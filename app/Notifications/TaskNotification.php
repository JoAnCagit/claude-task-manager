<?php

namespace App\Notifications;

use App\Models\Organization;
use App\Models\Task;
use App\Services\LocalDateTimeFormatter;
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
            ->filter(fn ($tasks): bool => $tasks->isNotEmpty())
            ->map(fn ($tasks, $key): string => $this->sectionTitles()[$key].': '.$tasks->count())
            ->implode(' · ');

        return FilamentNotification::make()
            ->title($this->subject())
            ->body($body)
            ->warning()
            ->getDatabaseMessage();
    }

    protected function describe(Task $task): string
    {
        $parts = ["{$task->titulo} ({$task->project->nombre})"];

        if ($task->fecha_limite) {
            $parts[] = app(LocalDateTimeFormatter::class)->format($task->fecha_limite);
        }

        if ($task->esperando_a) {
            $parts[] = "esperando a {$task->esperando_a} ({$task->waitingDays()} d)";
        }

        return implode(' · ', $parts);
    }
}
