<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Nombre de quien la resolvió cuando no es usuario de esta instalación (importada, o se eliminó su usuario).
            $table->string('resuelta_por_nombre')->nullable()->after('resuelta_por');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('resuelta_por_nombre');
        });
    }
};
