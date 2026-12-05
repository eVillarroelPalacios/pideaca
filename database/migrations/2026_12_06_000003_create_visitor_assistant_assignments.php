<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asignación de visitantes (sin cuenta) a asistentes, por email.
 * Un email = un asistente. Complementa assigned_assistant_id de users,
 * que solo cubre usuarios registrados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_assistant_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('email', 255)->unique();
            $table->foreignId('assistant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('assistant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_assistant_assignments');
    }
};
