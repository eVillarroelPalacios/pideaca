<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chat del trabajo: la conversacion entre el cliente y el prestador de una
// orden de servicio. Solo texto; se usa para coordinar la llegada y el
// trabajo en vivo.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_order_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_order_id');
            $table->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['service_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_messages');
    }
};
