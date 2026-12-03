<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tiempo estimado de entrega del pedido (hora prometida al confirmar).
 *
 * Lo fija el comercio al confirmar (preparación + viaje del repartidor) y
 * lo monitorean comercio, repartidor y cliente. Aditiva y reversible: no
 * toca ni borra nada existente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedSmallInteger('estimated_minutes')->nullable()->after('delivery_distance_km');
            $table->dateTime('estimated_delivery_at')->nullable()->after('estimated_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['estimated_minutes', 'estimated_delivery_at']);
        });
    }
};
