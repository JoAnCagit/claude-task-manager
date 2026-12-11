<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TABLES = ['organizations', 'projects', 'tasks'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            // Identificador estable entre instalaciones: los ids autoincrementales no coinciden entre equipos.
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('uuid')->nullable()->unique();
            });

            DB::table($name)->whereNull('uuid')->orderBy('id')->each(
                fn (object $row) => DB::table($name)->where('id', $row->id)->update(['uuid' => (string) Str::uuid()]),
            );
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['uuid']);
                $table->dropColumn('uuid');
            });
        }
    }
};
