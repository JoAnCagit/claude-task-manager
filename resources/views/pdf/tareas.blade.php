<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 1.2cm 1cm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #111827; }
        h1 { font-size: 14pt; margin: 0 0 2pt; }
        .meta { color: #4b5563; margin: 0 0 10pt; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { text-align: left; white-space: nowrap; font-weight: bold; color: #030712; background: #f3f4f6; border-bottom: 1px solid #9ca3af; padding: 4pt; }
        td { vertical-align: top; border-bottom: 1px solid #e5e7eb; padding: 4pt; }
        .codigo { font-family: "DejaVu Sans Mono", monospace; white-space: nowrap; }
        .titulo { font-weight: bold; }
        .descripcion { color: #4b5563; margin-top: 2pt; }
        .nowrap { white-space: nowrap; }
        .vencida { color: #dc2626; font-weight: bold; }
        .alta { color: #dc2626; }
        .vacio { color: #9ca3af; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="meta">
        {{ $tasks->count() }} {{ $tasks->count() === 1 ? 'tarea' : 'tareas' }} · Generado el {{ $generatedAt->format('d/m/Y H:i') }}
    </p>

    @php
        // Con «Tarea» marcada, la descripción va debajo del título en vez de en una columna aparte.
        $descriptionUnderTitle = isset($columns['titulo'], $columns['descripcion']);
        $tableColumns = $descriptionUnderTitle ? \Illuminate\Support\Arr::except($columns, 'descripcion') : $columns;
    @endphp

    <table>
        <thead>
            <tr>
                @foreach ($tableColumns as $label)
                    <th>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($tasks as $task)
                <tr>
                    @foreach (array_keys($tableColumns) as $column)
                        <td @class([
                            'codigo' => $column === 'codigo',
                            'nowrap' => in_array($column, ['estado', 'fecha_inicio', 'fecha_limite', 'resuelta_en', 'implementada_en'], true),
                            'alta' => $column === 'prioridad' && $task->prioridad === \App\Enums\TaskPriority::Alta,
                            'vencida' => $column === 'fecha_limite' && $task->isOverdue(),
                        ])>
                            @if ($column === 'titulo')
                                <div class="titulo">{{ $task->titulo }}</div>
                                @if ($descriptionUnderTitle && filled($task->descripcion))
                                    <div class="descripcion">{!! nl2br(e($task->descripcion)) !!}</div>
                                @endif
                            @else
                                {!! nl2br(e($export->value($task, $column))) !!}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($tableColumns) }}" class="vacio">No hay tareas.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
