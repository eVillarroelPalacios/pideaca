<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Centro de Soporte sobre Consultas y sugerencias (ventana única por rol).
 *
 * Solo agrega columnas nulables + tabla de respuestas. No toca ni borra
 * nada existente: el formulario público y la bandeja admin siguen igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_inquiries', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('role', 20)->nullable()->after('user_id');
            $table->string('priority', 10)->default('normal')->after('inquiry_type');
            $table->string('related_source', 10)->nullable()->after('priority');
            $table->unsignedBigInteger('related_id')->nullable()->after('related_source');
            $table->string('photo_path', 255)->nullable()->after('related_id');

            $table->index(['user_id', 'status']);
        });

        Schema::create('contact_inquiry_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_inquiry_replies');

        Schema::table('contact_inquiries', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['user_id', 'role', 'priority', 'related_source', 'related_id', 'photo_path']);
        });
    }
};
