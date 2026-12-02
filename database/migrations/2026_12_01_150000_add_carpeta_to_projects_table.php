<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Nombre de la carpeta del código (p. ej. «vuln»). Permite localizar el proyecto desde su repositorio.
            // No es única: varios proyectos pueden compartir el mismo repositorio.
            $table->string('carpeta')->nullable()->after('nombre');
            $table->index('carpeta');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['carpeta']);
            $table->dropColumn('carpeta');
        });
    }
};
