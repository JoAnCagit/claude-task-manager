<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La fecha límite y «esperando desde» pasan a ser solo un día. Los instantes guardados en UTC se convierten al día
 * que eran en `APP_TIMEZONE`, que tiene que ser la zona correcta antes de ejecutarla.
 */
return new class extends Migration
{
    public function up(): void
    {
        $toLocalDay = fn (?string $value): ?string => $value === null ? null
            : Carbon::parse($value, 'UTC')->setTimezone(config('app.timezone'))->format('Y-m-d');

        $this->convert('date', $toLocalDay, $toLocalDay);
    }

    public function down(): void
    {
        $toUtc = fn (?string $value, bool $endOfDay): ?string => $value === null ? null
            : Carbon::parse($value, config('app.timezone'))
                ->when($endOfDay, fn (Carbon $date) => $date->endOfDay())
                ->utc()->format('Y-m-d H:i:s');

        $this->convert('timestamp', fn (?string $value) => $toUtc($value, true), fn (?string $value) => $toUtc($value, false));
    }

    /** Lee los valores antes de cambiar el tipo, porque al cambiarlo se pierde la hora. No toca `updated_at`. */
    private function convert(string $type, Closure $dueDate, Closure $waitingSince): void
    {
        $tasks = DB::table('tasks')
            ->where(fn ($query) => $query->whereNotNull('fecha_limite')->orWhereNotNull('esperando_desde'))
            ->get(['id', 'fecha_limite', 'esperando_desde']);

        Schema::table('tasks', function (Blueprint $table) use ($type): void {
            $table->addColumn($type, 'fecha_limite')->nullable()->change();
            $table->addColumn($type, 'esperando_desde')->nullable()->change();
        });

        DB::transaction(fn () => $tasks->each(fn (object $task) => DB::table('tasks')->where('id', $task->id)->update([
            'fecha_limite' => $dueDate($task->fecha_limite),
            'esperando_desde' => $waitingSince($task->esperando_desde),
        ])));
    }
};
