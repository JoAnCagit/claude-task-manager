@php
    use App\Enums\TaskStatus;
    use App\Filament\Resources\Tasks\TaskResource;
    use App\Services\LocalDateTimeFormatter;

    $formatter = app(LocalDateTimeFormatter::class);
    $tasks = $getRecord()->tasks()
        ->orderByRaw('fecha_limite is null')->orderBy('fecha_limite')->orderBy('id')
        ->get()
        ->each(fn ($task) => $task->setRelation('project', $getRecord()));
    $groups = [];
    foreach (TaskStatus::cases() as $status) {
        $group = $tasks->where('estado', $status)->values();
        if ($group->isNotEmpty()) {
            $groups[$status->value] = $group;
        }
    }
@endphp

<div style="display: grid; gap: 1rem;">
    <style>
        .pv-list { list-style: none; margin: 0; padding: 0; }
        .pv-row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .25rem .75rem; padding: .55rem 0; border-top: 1px solid var(--gray-200); }
        .pv-row:first-child { border-top: 0; }
        .pv-row a { font-weight: 500; text-decoration: none; color: inherit; }
        .pv-row a:hover { text-decoration: underline; }
        .pv-id { color: var(--gray-500); font-weight: 400; font-variant-numeric: tabular-nums; }
        .pv-sub { font-size: .8rem; color: var(--gray-500); }
        .pv-over { color: var(--danger-600); font-weight: 600; }
        .dark .pv-row { border-color: rgba(255,255,255,.1); }
    </style>

    @forelse ($groups as $status => $items)
        @php($statusEnum = TaskStatus::from($status))
        <x-filament::section :heading="$statusEnum->label().' ('.$items->count().')'" collapsible :collapsed="$statusEnum->isClosed()">
            <ul class="pv-list">
                @foreach ($items as $task)
                    <li class="pv-row" wire:key="pt-{{ $task->id }}">
                        <a href="{{ TaskResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $task->getKey()]) }}"><span class="pv-id">{{ $task->codigo }}</span> {{ $task->titulo }}</a>
                        <span class="pv-sub {{ $task->isOverdue() ? 'pv-over' : '' }}">
                            @if ($task->fecha_limite){{ $task->isOverdue() ? 'Vencida · ' : '' }}{{ $formatter->format($task->fecha_limite) }} · @endif
                            @if ($task->estado === TaskStatus::Esperando)Esperando a {{ $task->waitingForSummary() }} ({{ $task->waitingDays() }} d)@endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @empty
        <x-filament::section>Este proyecto aún no tiene tareas.</x-filament::section>
    @endforelse
</div>
