<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class LocalDateTimeFormatter
{
    public function format(?Carbon $date, bool $withWeekday = true): string
    {
        if (! $date) {
            return 'Sin fecha';
        }

        return $date->copy()
            ->setTimezone(config('app.timezone'))
            ->locale('es')
            ->translatedFormat($withWeekday ? 'D d/m/Y' : 'd/m/Y');
    }

    /** Distancia en días hasta hoy: «hoy», «mañana», «hace 3 días». */
    public function relativeDay(?Carbon $date): ?string
    {
        $today = now()->startOfDay();

        return match (true) {
            $date === null => null,
            $date->isSameDay($today) => 'hoy',
            default => $date->copy()->startOfDay()->locale('es')->diffForHumans($today, [
                'syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW,
                'options' => CarbonInterface::ONE_DAY_WORDS,
            ]),
        };
    }
}
