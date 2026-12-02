<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Las tareas nuevas siempre llevan tipo; las anteriores quedan sin tipo hasta que se clasifiquen.
            $table->string('tipo')->nullable()->after('titulo');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('tipo');
        });
    }
};
