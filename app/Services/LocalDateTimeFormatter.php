<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class LocalDateTimeFormatter
{
    public function format(?Carbon $date): string
    {
        if (! $date) {
            return 'Sin fecha';
        }

        return $date->copy()
            ->setTimezone(config('app.timezone'))
            ->locale('es')
            ->translatedFormat('D d/m/Y');
    }
}
