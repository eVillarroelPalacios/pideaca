<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asistentes de soporte a nivel usuario: cada cliente puede tener un
 * asistente (usuario secundario) responsable. Sus casos actuales y
 * futuros quedan automáticamente bajo ese asistente. Columna nulable:
 * nada existente cambia y los usuarios quedan sin asignar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('assigned_assistant_id')->nullable()->after('type_user_id')->constrained('users')->nullOnDelete();

            $table->index('assigned_assistant_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['assigned_assistant_id']);
            $table->dropConstrainedForeignId('assigned_assistant_id');
        });
    }
};
