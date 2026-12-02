<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Lo que se pide (antes «notas»).
            $table->renameColumn('notas', 'descripcion');
        });

        Schema::table('tasks', function (Blueprint $table) {
            // Cómo se resolvió: qué provocaba el problema y qué se hizo.
            $table->text('causa')->nullable()->after('descripcion');
            $table->text('solucion')->nullable()->after('causa');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['causa', 'solucion']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->renameColumn('descripcion', 'notas');
        });
    }
};
