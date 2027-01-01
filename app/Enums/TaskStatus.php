<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Pendiente = 'pendiente';
    case EnCurso = 'en curso';
    case Esperando = 'esperando';
    /** Hecha, pero aún sin aplicar en producción (por ejemplo, en fase de prueba). */
    case Resuelta = 'resuelta';
    /** Ya aplicada en producción. */
    case Implementada = 'implementada';
    /** No se va a hacer: duplicada, fusionada con otra o descartada. */
    case Cancelada = 'cancelada';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::EnCurso => 'En curso',
            self::Esperando => 'Esperando',
            self::Resuelta => 'Resuelta',
            self::Implementada => 'Implementada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pendiente => 'info',
            self::EnCurso => 'primary',
            self::Esperando => 'warning',
            self::Resuelta => 'success',
            self::Implementada => 'teal',
            self::Cancelada => 'gray',
        };
    }

    /** Resuelta, implementada o cancelada: ya no cuenta como pendiente ni puede vencer. */
    public function isClosed(): bool
    {
        return in_array($this, self::closed(), true);
    }

    /** @return list<self> */
    public static function closed(): array
    {
        return [self::Resuelta, self::Implementada, self::Cancelada];
    }

    /** @return list<string> */
    public static function closedValues(): array
    {
        return array_map(fn (self $status): string => $status->value, self::closed());
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(
            fn (self $status): array => [$status->value => $status->label()],
        )->all();
    }
}
