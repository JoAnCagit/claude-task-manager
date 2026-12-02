<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            // Se mantiene aunque se pueda deducir del proyecto: es la columna de tenant de Filament
            // y permite filtrar e indexar por organización sin pasar por `projects`.
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->string('titulo');
            $table->string('prioridad')->default('normal');
            $table->string('estado')->default('pendiente');
            $table->timestamp('fecha_limite')->nullable();
            $table->string('esperando_a')->nullable();
            $table->timestamp('esperando_desde')->nullable();
            $table->timestamp('resuelta_en')->nullable();
            $table->timestamp('vencida_avisada_en')->nullable();
            $table->text('notas')->nullable();
            $table->json('imagenes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // La BD impide que una tarea apunte a un proyecto de otra organización.
            $table->foreign(['project_id', 'organization_id'])
                ->references(['id', 'organization_id'])->on('projects')
                ->cascadeOnDelete();

            $table->index(['project_id', 'organization_id']);
            $table->index(['organization_id', 'estado', 'fecha_limite']);
            $table->index(['organization_id', 'estado', 'esperando_desde']);
            $table->index(['organization_id', 'estado', 'resuelta_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
