@php
    use App\Enums\TaskPriority;
    use App\Enums\TaskStatus;
    use App\Services\LocalDateTimeFormatter;

    $board = $this->board();
    $formatter = app(LocalDateTimeFormatter::class);
    $columnTone = [
        'pendiente' => '--tone: var(--info-500); --card: var(--info-100); --edge: var(--info-300); --card-dark: var(--info-500)',
        'en curso' => '--tone: #fde68a; --card: #fff9c4; --edge: #f5d04a; --card-dark: #fde68a',
        'esperando' => '--tone: var(--warning-500); --card: var(--warning-100); --edge: var(--warning-300); --card-dark: var(--warning-500)',
        'resuelta' => '--tone: var(--success-500); --card: var(--success-100); --edge: var(--success-300); --card-dark: var(--success-500)',
        'implementada' => '--tone: #14b8a6; --card: #ccfbf1; --edge: #5eead4; --card-dark: #5eead4',
    ];
@endphp

<x-filament-panels::page>
    <style>
        .kb-filters { display: flex; flex-wrap: wrap; gap: .75rem 1rem; align-items: end; }
        .kb-filters label { display: grid; gap: .25rem; font-size: .875rem; }
        .kb-filters select { border-radius: .5rem; border: 1px solid var(--gray-300); padding: .4rem 2rem .4rem .75rem; background: transparent; font-size: .875rem; }
        .kb-board { width: 100%; min-width: 0; max-width: 100%; box-sizing: border-box; display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: .75rem; overflow-x: visible; padding-bottom: .5rem; align-items: start; }
        .kb-col { min-width: 0; background: var(--gray-100); border-radius: .75rem; border: 1px solid color-mix(in oklab, var(--tone) 80%, black); border-top-width: 4px; display: flex; flex-direction: column; min-height: 8rem; transition: box-shadow .15s, background .15s; }
        .kb-col.is-over { box-shadow: 0 0 0 2px var(--tone); background: var(--gray-200); }
        .kb-head { display: flex; justify-content: space-between; align-items: center; padding: .75rem .9rem .5rem; font-weight: 600; font-size: .9rem; }
        .kb-count { font-size: .75rem; font-weight: 600; padding: .1rem .5rem; border-radius: 999px; background: var(--gray-200); }
        .kb-list { display: grid; grid-template-columns: minmax(0, 1fr); gap: .6rem; padding: .25rem .6rem .75rem; min-height: 4rem; }
        .kb-card { background: var(--card); border: 1px solid color-mix(in oklab, var(--edge) 65%, black); border-radius: .6rem; padding: .75rem .85rem .65rem; box-shadow: 0 1px 2px rgba(0,0,0,.06), 0 2px 6px -2px rgba(0,0,0,.08); cursor: grab; display: grid; gap: .5rem; transition: box-shadow .15s, transform .15s; }
        .kb-card:hover { box-shadow: 0 2px 4px rgba(0,0,0,.08), 0 6px 14px -4px rgba(0,0,0,.14); transform: translateY(-1px); }
        .kb-card:active { cursor: grabbing; }
        .kb-card.is-dragging { opacity: .4; }
        .kb-card.is-overdue { box-shadow: inset 3px 0 0 var(--danger-500), 0 1px 2px rgba(0,0,0,.06); }
        .kb-eyebrow { font-size: .75rem; font-weight: 600; color: var(--gray-500); }
        .kb-title { font-weight: 600; font-size: .925rem; line-height: 1.35; letter-spacing: -.01em; text-decoration: none; color: var(--gray-900); overflow-wrap: anywhere; }
        .kb-title:hover { text-decoration: underline; text-decoration-color: color-mix(in oklab, currentColor 35%, transparent); text-underline-offset: 2px; }
        .kb-meta { display: flex; flex-wrap: wrap; gap: .3rem; font-size: .72rem; color: var(--gray-600); align-items: center; }
        .kb-foot { padding-top: .45rem; border-top: 1px solid color-mix(in oklab, var(--edge) 60%, transparent); }
        .kb-tag { display: inline-flex; align-items: center; gap: .25rem; padding: .1rem .5rem; border-radius: .4rem; font-weight: 500; background: rgba(255,255,255,.7); border: 1px solid color-mix(in oklab, var(--edge) 70%, transparent); }
        .kb-tag.plain { background: none; border: 0; padding: 0; }
        .kb-ico { width: .85rem; height: .85rem; opacity: .7; }
        .kb-tag.danger { background: color-mix(in oklab, var(--danger-500) 12%, transparent); border-color: color-mix(in oklab, var(--danger-500) 30%, transparent); color: var(--danger-600); font-weight: 600; }
        .kb-tag.warning { background: color-mix(in oklab, var(--warning-500) 12%, transparent); border-color: color-mix(in oklab, var(--warning-500) 30%, transparent); color: var(--warning-600); }
        .kb-tag.high { background: color-mix(in oklab, var(--danger-500) 10%, transparent); border-color: color-mix(in oklab, var(--danger-500) 28%, transparent); color: var(--danger-600); }
        .kb-empty, .kb-more { font-size: .8rem; color: var(--gray-500); text-align: center; padding: .5rem; }
        .dark .kb-col { background: rgba(255,255,255,.04); border-color: var(--tone); }
        .dark .kb-col.is-over { background: rgba(255,255,255,.09); }
        .dark .kb-count, .dark .kb-tag { background: rgba(255,255,255,.1); }
        .dark .kb-card { background: color-mix(in oklab, var(--card-dark) 18%, var(--gray-900)); border-color: color-mix(in oklab, var(--card-dark) 45%, var(--gray-900)); box-shadow: 0 1px 2px rgba(0,0,0,.5); }
        .dark .kb-title { color: var(--gray-50); }
        .dark .kb-meta, .dark .kb-eyebrow { color: var(--gray-400); }
        .dark .kb-tag { border-color: rgba(255,255,255,.12); }
        .dark .kb-tag.plain { background: none; }
        .dark .kb-foot { border-top-color: rgba(255,255,255,.1); }
        .dark .kb-filters select { border-color: rgba(255,255,255,.15); color: inherit; }
        .dark .kb-filters option { color: #111; }
    </style>

    <div class="kb-filters">
        <label>
            <span>Proyecto</span>
            <select wire:model.live="projectId">
                <option value="">Todos los proyectos</option>
                @foreach ($this->projectOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <span class="kb-more" style="padding: 0">Arrastra una tarjeta a otra columna para cambiar su estado. Orden: prioridad y luego fecha límite.</span>
    </div>

    <div
        class="kb-board"
        x-data="{ dragging: null, over: null }"
    >
        @foreach ($board as $key => $column)
            @php($status = $column['status'])
            <section
                class="kb-col"
                :class="{ 'is-over': over === '{{ $key }}' }"
                style="{{ $columnTone[$key] }}"
                wire:key="col-{{ $key }}"
                x-on:dragover.prevent="over = '{{ $key }}'"
                x-on:dragleave="if (! $el.contains($event.relatedTarget)) { over = null; }"
                x-on:drop.prevent="if (dragging !== null) { $wire.moveTask(dragging, '{{ $key }}'); } dragging = null; over = null"
            >
                <header class="kb-head">
                    <span>{{ $status->label() }}</span>
                    <span class="kb-count">{{ $column['total'] }}</span>
                </header>

                <div class="kb-list">
                    @forelse ($column['tasks'] as $task)
                        <article
                            class="kb-card {{ $task->isOverdue() ? 'is-overdue' : '' }}"
                            wire:key="card-{{ $task->id }}"
                            data-id="{{ $task->id }}"
                            draggable="true"
                            x-on:dragstart="dragging = {{ $task->id }}; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', '{{ $task->id }}'); $el.classList.add('is-dragging')"
                            x-on:dragend="dragging = null; over = null; $el.classList.remove('is-dragging')"
                        >
                            <span class="kb-eyebrow">{{ $task->codigo }} · {{ $task->project->nombre }}</span>
                            <a class="kb-title" href="{{ $this->editUrl($task) }}">{{ $task->titulo }}</a>

                            @if ($task->tipo || $task->prioridad === TaskPriority::Alta)
                                <div class="kb-meta">
                                    @if ($task->tipo)
                                        <span class="kb-tag">{{ $task->tipo->label() }}</span>
                                    @endif
                                    @if ($task->prioridad === TaskPriority::Alta)
                                        <span class="kb-tag high">Prioridad alta</span>
                                    @endif
                                </div>
                            @endif

                            @if ($task->fecha_limite || $task->estado === TaskStatus::Esperando)
                                <div class="kb-meta kb-foot">
                                    @if ($task->fecha_limite)
                                        <span class="kb-tag {{ $task->isOverdue() ? 'danger' : 'plain' }}">
                                            <x-filament::icon icon="heroicon-m-calendar" class="kb-ico" />
                                            {{ $task->isOverdue() ? 'Vencida · ' : '' }}{{ $formatter->format($task->fecha_limite) }}
                                        </span>
                                    @endif
                                    @if ($task->estado === TaskStatus::Esperando)
                                        <span class="kb-tag warning" title="{{ $task->esperando_a }}">Esperando a {{ Str::limit($task->waitingForSummary(), 40) }} · {{ $task->waitingDays() }} d</span>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @empty
                        <div class="kb-empty">Sin tareas</div>
                    @endforelse

                    @if ($column['total'] > $column['tasks']->count())
                        <div class="kb-more">
                            Se muestran {{ $column['tasks']->count() }} de {{ $column['total'] }}. El resto está en la lista de tareas.
                        </div>
                    @endif
                </div>

                @if ($status->isClosed())
                    <div class="kb-more">Últimos {{ \App\Filament\Pages\TaskBoard::RESOLVED_DAYS }} días</div>
                @endif
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
