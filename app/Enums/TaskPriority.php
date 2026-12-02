<?php

namespace App\Enums;

enum TaskPriority: string
{
    case Baja = 'baja';
    case Normal = 'normal';
    case Alta = 'alta';

    public function label(): string
    {
        return match ($this) {
            self::Baja => 'Baja',
            self::Normal => 'Normal',
            self::Alta => 'Alta',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Baja => 'gray',
            self::Normal => 'info',
            self::Alta => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(
            fn (self $priority): array => [$priority->value => $priority->label()],
        )->all();
    }
}
