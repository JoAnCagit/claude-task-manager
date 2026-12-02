<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Día en que se pidió o se decidió hacer la tarea (solo fecha, hora local). Sirve para saber su antigüedad.
            $table->date('fecha_inicio')->nullable()->after('titulo');
        });

        // Las tareas que ya existían empiezan el día (local) en que se crearon. `created_at` está en UTC.
        DB::table('tasks')->whereNull('fecha_inicio')->orderBy('id')->select(['id', 'created_at'])
            ->each(function (object $task): void {
                $fecha = $task->created_at
                    ? Carbon::parse($task->created_at, 'UTC')->setTimezone(config('app.timezone'))
                    : now();

                DB::table('tasks')->where('id', $task->id)->update(['fecha_inicio' => $fecha->toDateString()]);
            });

        Schema::table('tasks', function (Blueprint $table) {
            $table->date('fecha_inicio')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('fecha_inicio');
        });
    }
};
