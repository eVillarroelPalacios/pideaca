<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Origen del cobro: desde que aplicacion (web o movil) y desde que ventana
// se lanzo el pago, para devolver al usuario a esa misma pantalla cuando
// Mercado Pago termina de procesar el cobro.
// return_path guarda el destino ya resuelto (ruta web o deep link de la app).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->string('origin_app', 20)->nullable()->after('method');
            $table->string('origin_screen', 40)->nullable()->after('origin_app');
            $table->string('origin_ref', 120)->nullable()->after('origin_screen');
            $table->string('return_path', 255)->nullable()->after('origin_ref');
        });
    }

    public function down(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->dropColumn([
                'origin_app',
                'origin_screen',
                'origin_ref',
                'return_path',
            ]);
        });
    }
};
