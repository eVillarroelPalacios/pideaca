<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Columnas aditivas (nulables/con default): ningún registro existente
     * cambia y ningún código que no las use se ve afectado.
     * - charges.refunded_amount: lo ya devuelto vía reembolsos (total o parcial).
     * - orders.delivery_pin_attempts: intentos fallidos de PIN (antifraude).
     */
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->decimal('refunded_amount', 12, 2)->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('delivery_pin_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->dropColumn('refunded_amount');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('delivery_pin_attempts');
        });
    }
};
