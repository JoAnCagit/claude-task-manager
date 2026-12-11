<?php

use App\Models\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Prefijo corto y único del proyecto (p. ej. «GES»); junto al número de la tarea forma su código (GES-12).
            $table->string('codigo', 6)->nullable()->unique()->after('uuid');
            // Último número de tarea entregado; no baja nunca, así que los números no se reutilizan.
            $table->unsignedInteger('contador_tareas')->default(0)->after('estado');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('numero')->nullable()->after('project_id');
            $table->unique(['project_id', 'numero']);
        });

        $taken = [];

        foreach (DB::table('projects')->orderBy('id')->get() as $project) {
            $code = Project::suggestCode($project->nombre, $taken);
            $taken[] = $code;
            $count = 0;

            foreach (DB::table('tasks')->where('project_id', $project->id)->orderBy('id')->pluck('id') as $taskId) {
                DB::table('tasks')->where('id', $taskId)->update(['numero' => ++$count]);
            }

            DB::table('projects')->where('id', $project->id)->update(['codigo' => $code, 'contador_tareas' => $count]);
        }

        // Ya con todos los proyectos codificados, el código pasa a ser obligatorio.
        Schema::table('projects', function (Blueprint $table) {
            $table->string('codigo', 6)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'numero']);
            $table->dropColumn('numero');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['codigo']);
            $table->dropColumn(['codigo', 'contador_tareas']);
        });
    }
};
