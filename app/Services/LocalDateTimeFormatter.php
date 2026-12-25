<?php

namespace App\Services;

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
}
