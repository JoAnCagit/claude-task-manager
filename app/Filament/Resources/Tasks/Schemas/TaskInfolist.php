<?php

namespace App\Filament\Resources\Tasks\Schemas;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Resources\Tasks\Tables\TasksTable;
use App\Models\Task;
use App\Services\LocalDateTimeFormatter;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/** Detalle completo de una tarea (modal "Ver detalles" de la tabla). */
class TaskInfolist
{
    /** @return array<int, Component> */
    public static function components(): array
    {
        return [
            static::summary(),
            Section::make('Descripción')
                ->icon(Heroicon::OutlinedDocumentText)
                ->compact()
                ->schema([
                    static::text('descripcion')
                        ->hiddenLabel()
                        ->placeholder('Sin descripción'),
                ]),
            Section::make('Capturas de pantalla')
                ->icon(Heroicon::OutlinedPhoto)
                ->compact()
                ->collapsible()
                ->visible(fn (Task $record): bool => filled($record->imagenes))
                ->schema([
                    ViewEntry::make('imagenes')
                        ->hiddenLabel()
                        ->view('filament.tasks.imagenes-modal', fn (Task $record): array => ['record' => $record]),
                ]),
            // La resolución va siempre al final: cierra la historia de la tarea.
            Section::make(fn (Task $record): string => $record->estado === TaskStatus::Cancelada ? 'Cancelación' : 'Resolución')
                ->icon(fn (Task $record): Heroicon => $record->estado === TaskStatus::Cancelada ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                ->compact()
                ->visible(fn (Task $record): bool => filled($record->causa) || filled($record->solucion))
                ->schema([
                    static::text('causa')
                        ->label('Causa del problema')
                        ->visible(fn (Task $record): bool => filled($record->causa)),
                    static::text('solucion')
                        ->label(fn (Task $record): string => $record->estado === TaskStatus::Cancelada ? 'Motivo' : 'Solución')
                        ->visible(fn (Task $record): bool => filled($record->solucion)),
                ]),
            TextEntry::make('registro')
                ->hiddenLabel()
                ->state(fn (Task $record): string => 'Creada el '.static::date($record->created_at)
                    .' · Última modificación el '.static::date($record->updated_at))
                ->icon(Heroicon::OutlinedClock)
                ->size(TextSize::ExtraSmall)
                ->color('gray'),
        ];
    }

    /**
     * Ficha compacta en una sola tarjeta: el proyecto como título, una fila con las
     * etiquetas de clasificación (estado, prioridad, tipo) y debajo las fechas.
     */
    private static function summary(): Section
    {
        return Section::make(fn (Task $record): ?string => $record->project?->nombre)
            ->icon(Heroicon::OutlinedFolder)
            ->iconColor('primary')
            ->compact()
            ->schema([
                Grid::make(['default' => 2, 'sm' => 3])->schema([
                    TextEntry::make('estado')
                        ->label('Estado')
                        ->badge()
                        ->formatStateUsing(fn (?TaskStatus $state): ?string => $state?->label())
                        ->color(fn (?TaskStatus $state): string => $state?->color() ?? 'gray'),
                    TextEntry::make('prioridad')
                        ->label('Prioridad')
                        ->badge()
                        ->formatStateUsing(fn (?TaskPriority $state): ?string => $state?->label())
                        ->color(fn (?TaskPriority $state): string => $state?->color() ?? 'gray'),
                    TextEntry::make('tipo')
                        ->label('Tipo')
                        ->badge()
                        ->formatStateUsing(fn (?TaskType $state): ?string => $state?->label())
                        ->color(fn (?TaskType $state): string => $state?->color() ?? 'gray')
                        ->icon(fn (?TaskType $state): ?string => $state?->icon())
                        ->placeholder('Sin tipo'),
                ]),
                static::dates(),
            ]);
    }

    /** Plazos y seguimiento: solo se muestran las fechas que aplican a la tarea. */
    private static function dates(): Grid
    {
        return Grid::make(['default' => 2, 'sm' => 4])
            ->schema([
                TextEntry::make('fecha_inicio')
                    ->label('Fecha de inicio')
                    ->formatStateUsing(fn (?Carbon $state): string => static::date($state)),
                TextEntry::make('antiguedad')
                    ->label(fn (Task $record): string => $record->estado->isClosed() ? 'Tiempo de resolución' : 'Antigüedad')
                    ->state(fn (Task $record): string => static::age($record))
                    // De las canceladas no se guarda la fecha: no hay tiempo de resolución que mostrar.
                    ->visible(fn (Task $record): bool => $record->estado !== TaskStatus::Cancelada),
                TextEntry::make('fecha_limite')
                    ->label('Fecha límite')
                    ->state(fn (Task $record): string => static::date($record->fecha_limite))
                    ->color(fn (Task $record): ?string => match (true) {
                        $record->isOverdue() => 'danger',
                        $record->fecha_limite === null => 'gray',
                        default => null,
                    })
                    ->icon(fn (Task $record): ?Heroicon => $record->isOverdue() ? Heroicon::OutlinedExclamationTriangle : null)
                    ->weight(fn (Task $record): ?FontWeight => $record->isOverdue() ? FontWeight::SemiBold : null),
                static::text('esperando_a')
                    ->label('Esperando a')
                    ->visible(fn (Task $record): bool => filled($record->esperando_a)),
                TextEntry::make('esperando_desde')
                    ->label('Esperando desde')
                    ->formatStateUsing(fn (?Carbon $state): string => static::date($state))
                    ->visible(fn (Task $record): bool => $record->esperando_desde !== null),
                TextEntry::make('resuelta_en')
                    ->label('Resuelta el')
                    ->formatStateUsing(fn (?Carbon $state): string => static::date($state))
                    ->color('success')
                    ->visible(fn (Task $record): bool => $record->resuelta_en !== null),
                TextEntry::make('resuelta_por')
                    ->label('Resuelta por')
                    ->state(fn (Task $record): ?string => $record->resolverName())
                    ->placeholder('Sin registrar')
                    ->visible(fn (Task $record): bool => $record->resuelta_en !== null),
                TextEntry::make('implementada_en')
                    ->label('Implementada el')
                    ->formatStateUsing(fn (?Carbon $state): string => static::date($state))
                    ->color('success')
                    ->visible(fn (Task $record): bool => $record->implementada_en !== null),
                TextEntry::make('vencida_avisada_en')
                    ->label('Aviso de vencida enviado')
                    ->formatStateUsing(fn (?Carbon $state): string => static::date($state))
                    ->visible(fn (Task $record): bool => $record->vencida_avisada_en !== null),
            ]);
    }

    /** Texto plano largo: se conservan los saltos de línea. */
    private static function text(string $field): TextEntry
    {
        return TextEntry::make($field)
            ->formatStateUsing(fn (?string $state): HtmlString => new HtmlString(nl2br(e($state))))
            ->prose();
    }

    /** Abiertas: días que lleva. Cerradas: cuánto se tardó en resolverla. */
    private static function age(Task $record): string
    {
        $days = TasksTable::daysText($record->ageDays());

        if ($record->estado->isClosed()) {
            return $days ?? 'El mismo día';
        }

        return $days ?? 'Hoy';
    }

    private static function date(?Carbon $date): string
    {
        return app(LocalDateTimeFormatter::class)->format($date);
    }
}
