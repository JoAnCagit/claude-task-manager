<?php

namespace App\Casts;

use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un día del calendario, sin hora: se guarda tal cual y no cambia con la zona horaria.
 * Si se asigna un instante, cuenta el día que era en la zona horaria de la aplicación.
 */
class LocalDate implements CastsAttributes, SerializesCastableAttributes
{
    public const FORMAT = 'Y-m-d';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, config('app.timezone'))->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if (blank($value)) {
            return null;
        }

        return self::toStorage($value instanceof DateTimeInterface
            ? $value
            : Carbon::parse($value, config('app.timezone')));
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        // `$value` puede llegar ya convertido a texto en UTC, que sería otro día: se usa el valor guardado.
        return $this->get($model, $key, $attributes[$key] ?? null, $attributes)?->format(self::FORMAT);
    }

    public static function toStorage(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->setTimezone(config('app.timezone'))->format(self::FORMAT);
    }
}
