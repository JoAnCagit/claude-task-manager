<?php

namespace App\Filament\Resources\Tasks\Schemas;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class TaskForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(6)
            ->components([
                TextInput::make('titulo')
                    ->label('Título')
                    ->required()
                    ->maxLength(255)
                    ->autofocus()
                    ->columnSpanFull(),
                static::projectSelect()->columnSpan(2),
                static::typeSelect()->columnSpan(2),
                static::startDatePicker()->columnSpan(2),
                Select::make('estado')
                    ->label('Estado')
                    ->options(TaskStatus::options())
                    ->default(TaskStatus::Pendiente->value)
                    ->live()
                    ->required()
                    ->columnSpan(2),
                Select::make('prioridad')
                    ->label('Prioridad')
                    ->options(TaskPriority::options())
                    ->default(TaskPriority::Normal->value)
                    ->required()
                    ->columnSpan(2),
                static::dueDatePicker()->columnSpan(2),
                Textarea::make('esperando_a')
                    ->label('Esperando a / de qué depende')
                    ->helperText('Si es una lista, pon una cosa por línea.')
                    ->rows(2)
                    ->autosize()
                    ->required(fn (Get $get): bool => $get('estado') === TaskStatus::Esperando->value)
                    ->visible(fn (Get $get): bool => $get('estado') === TaskStatus::Esperando->value)
                    ->columnSpanFull(),
                Textarea::make('descripcion')
                    ->label('Descripción')
                    ->rows(4)
                    ->columnSpanFull(),
                static::imagesUpload()->columnSpanFull(),
                // Cómo se resolvió (siempre al final): solo tiene sentido cuando la tarea ya está cerrada.
                Textarea::make('causa')
                    ->label('Causa del problema')
                    ->rows(2)
                    ->visible(fn (Get $get): bool => static::isClosed($get('estado')) && ! static::isCanceled($get('estado')))
                    ->columnSpanFull(),
                Textarea::make('solucion')
                    ->label(fn (Get $get): string => static::isCanceled($get('estado')) ? 'Motivo de la cancelación' : 'Solución')
                    ->rows(3)
                    ->visible(fn (Get $get): bool => static::isClosed($get('estado')))
                    ->columnSpanFull(),
            ]);
    }

    private static function isClosed(TaskStatus|string|null $estado): bool
    {
        return static::status($estado)?->isClosed() ?? false;
    }

    private static function isCanceled(TaskStatus|string|null $estado): bool
    {
        return static::status($estado) === TaskStatus::Cancelada;
    }

    private static function status(TaskStatus|string|null $estado): ?TaskStatus
    {
        return $estado instanceof TaskStatus ? $estado : TaskStatus::tryFrom((string) $estado);
    }

    /** Qué clase de trabajo es (también lo usa la captura rápida). */
    public static function typeSelect(): Select
    {
        return Select::make('tipo')
            ->label('Tipo')
            ->options(TaskType::options())
            ->default(TaskType::Funcionalidad->value)
            ->selectablePlaceholder(false)
            ->required();
    }

    /** Selector de proyecto de la organización actual (también lo usa la captura rápida). */
    public static function projectSelect(): Select
    {
        return Select::make('project_id')
            ->label('Proyecto')
            ->options(fn (): array => Project::query()
                ->where('organization_id', Filament::getTenant()?->getKey())
                ->orderBy('nombre')
                ->pluck('nombre', 'id')
                ->all())
            ->searchable()
            ->required();
    }

    /** Día en que se indicó hacer la tarea; de ahí sale su antigüedad (también lo usa la captura rápida). */
    public static function startDatePicker(): DatePicker
    {
        return DatePicker::make('fecha_inicio')
            ->label('Fecha de inicio')
            ->helperText('Cuándo se pidió o se decidió hacerla.')
            ->native()
            ->default(fn (): string => now()->toDateString())
            ->maxDate(fn (): string => now()->toDateString())
            ->required();
    }

    /** Solo fecha: la tarea vence al terminar ese día. */
    public static function dueDatePicker(): DatePicker
    {
        return DatePicker::make('fecha_limite')
            ->label('Fecha límite')
            // Campo nativo: se escribe con máscara (dd/mm/aaaa, saltando de segmento solo) o se elige en el calendario.
            ->native()
            ->nullable();
    }

    /** Capturas de pantalla: se guardan en disco y en BD solo la ruta. Admite pegar (Ctrl+V) desde el portapapeles. */
    public static function imagesUpload(): FileUpload
    {
        return FileUpload::make('imagenes')
            ->label('Capturas de pantalla')
            ->helperText('Arrastra, selecciona o pega (Ctrl+V) las imágenes.')
            ->image()
            ->multiple()
            ->maxFiles(5)
            ->maxSize(5120)
            ->disk('public')
            ->directory('tareas')
            ->visibility('public')
            ->openable()
            ->downloadable()
            // Pegado nativo desactivado: lo gestiona el manejador de abajo (una sola vez por pegado).
            ->pasteable(false)
            ->extraAlpineAttributes([
                'x-on:paste.window' => <<<'JS'
                    const files = Array.from($event.clipboardData?.files ?? []).filter(f => f.type.startsWith('image/'));
                    if (! files.length || ! pond || $el.offsetParent === null) { return; }
                    $event.preventDefault();
                    $event.stopImmediatePropagation();
                    const f = files[0];
                    pond.addFile(new File([f], `captura-${Date.now()}.${f.type.split('/')[1] || 'png'}`, { type: f.type }));
                    JS,
            ]);
    }
}
