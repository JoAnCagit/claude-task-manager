<?php

namespace App\Enums;

/** Qué clase de trabajo es la tarea. Sigue los tipos de los commits convencionales de git. */
enum TaskType: string
{
    case Funcionalidad = 'funcionalidad';   // feat
    case Correccion = 'correccion';         // fix
    case Refactorizacion = 'refactorizacion'; // refactor
    case Rendimiento = 'rendimiento';       // perf
    case Estilo = 'estilo';                 // style
    case Pruebas = 'pruebas';               // test
    case Documentacion = 'documentacion';   // docs
    case Mantenimiento = 'mantenimiento';   // chore: todo lo demás

    public function label(): string
    {
        return match ($this) {
            self::Funcionalidad => 'Funcionalidad nueva',
            self::Correccion => 'Corrección de error',
            self::Refactorizacion => 'Refactorización',
            self::Rendimiento => 'Rendimiento',
            self::Estilo => 'Estilo / formato',
            self::Pruebas => 'Pruebas',
            self::Documentacion => 'Documentación',
            self::Mantenimiento => 'Mantenimiento / otro',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Funcionalidad => 'success',
            self::Correccion => 'danger',
            self::Refactorizacion => 'info',
            self::Rendimiento => 'warning',
            default => 'gray',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Funcionalidad => 'heroicon-m-sparkles',
            self::Correccion => 'heroicon-m-bug-ant',
            self::Refactorizacion => 'heroicon-m-arrow-path',
            self::Rendimiento => 'heroicon-m-bolt',
            self::Estilo => 'heroicon-m-paint-brush',
            self::Pruebas => 'heroicon-m-beaker',
            self::Documentacion => 'heroicon-m-document-text',
            self::Mantenimiento => 'heroicon-m-wrench-screwdriver',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(
            fn (self $type): array => [$type->value => $type->label()],
        )->all();
    }
}
