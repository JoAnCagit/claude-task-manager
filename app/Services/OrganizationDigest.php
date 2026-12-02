<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Task;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** Reúne, para una sola organización, lo que debe aparecer en el resumen diario. */
class OrganizationDigest
{
    /** @var array<string, Collection<int, Task>> */
    public readonly array $sections;

    public function __construct(public readonly Organization $organization, ?Carbon $at = null)
    {
        $at ??= now();
        $tomorrow = $at->copy()->addDay()->startOfDay();
        $days = max(1, (int) config('tasks.digest_upcoming_days', 3));

        $this->sections = [
            'atrasadas' => $this->tasks()->overdue($at)->orderBy('fecha_limite')->get(),
            'hoy' => $this->tasks()->dueBetween($at, $tomorrow)->orderBy('fecha_limite')->get(),
            'proximas' => $this->tasks()->dueBetween($tomorrow, $tomorrow->copy()->addDays($days))->orderBy('fecha_limite')->get(),
            'esperando' => $this->tasks()->waitingTooLong($at)->orderBy('esperando_desde')->get(),
        ];
    }

    public function isEmpty(): bool
    {
        return collect($this->sections)->every(fn (Collection $tasks): bool => $tasks->isEmpty());
    }

    public static function titles(): array
    {
        return [
            'atrasadas' => 'Atrasadas',
            'hoy' => 'Vencen hoy',
            'proximas' => 'Próximos '.max(1, (int) config('tasks.digest_upcoming_days', 3)).' días',
            'esperando' => 'Esperando desde hace tiempo',
        ];
    }

    private function tasks()
    {
        return Task::query()
            ->where('organization_id', $this->organization->getKey())
            ->with('project');
    }
}
