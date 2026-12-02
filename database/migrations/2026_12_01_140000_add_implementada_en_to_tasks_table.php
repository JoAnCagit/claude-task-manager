<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Cuándo se aplicó en producción (estado «implementada»).
            $table->timestamp('implementada_en')->nullable()->after('resuelta_en');
            $table->index(['organization_id', 'estado', 'implementada_en']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'estado', 'implementada_en']);
            $table->dropColumn('implementada_en');
        });
    }
};
