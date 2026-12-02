<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Activo = 'activo';
    case EnPausa = 'en pausa';
    case Cerrado = 'cerrado';

    public function label(): string
    {
        return match ($this) {
            self::Activo => 'Activo',
            self::EnPausa => 'En pausa',
            self::Cerrado => 'Cerrado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Activo => 'success',
            self::EnPausa => 'warning',
            self::Cerrado => 'gray',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(
            fn (self $status): array => [$status->value => $status->label()],
        )->all();
    }
}
