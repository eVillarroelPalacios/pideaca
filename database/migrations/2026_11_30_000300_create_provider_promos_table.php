<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Promociones gestionadas por el prestador ("Mis promociones").
     * Tabla NUEVA: nada existente cambia. El texto libre legacy
     * (providers.promo) sigue funcionando como fallback.
     */
    public function up(): void
    {
        Schema::create('provider_promos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->string('titulo', 120);
            $table->string('tipo', 10)->default('percent');
            $table->decimal('valor', 10, 2);
            $table->string('aplica_a', 15)->default('all');
            $table->json('service_types')->nullable();
            $table->date('vigente_desde')->nullable();
            $table->date('vigente_hasta')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();

            $table->index(['provider_id', 'activa']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_promos');
    }
};
