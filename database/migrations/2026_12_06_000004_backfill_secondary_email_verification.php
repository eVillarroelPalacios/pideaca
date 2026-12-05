<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;

/**
 * Backfill de activación para secundarios existentes: solo los que no
 * tienen verificación y cuyo principal SÍ la tiene heredan su timestamp.
 * No toca principales, ni secundarios ya verificados, ni cuentas sin
 * verificar. Irreversible por diseño (down no-op): los nuevos secundarios
 * heredan al crearse.
 */
return new class extends Migration
{
    public function up(): void
    {
        User::whereNotNull('email_verified_at')->chunkById(200, function ($principals) {
            foreach ($principals as $principal) {
                $email = strtolower(trim((string) $principal->email));
                if ($email === '') {
                    continue;
                }

                $isPrincipal = ! User::whereRaw('LOWER(email) = ?', [$email])
                    ->where('id', '<', $principal->id)
                    ->exists();

                if (! $isPrincipal) {
                    continue;
                }

                User::whereRaw('LOWER(email) = ?', [$email])
                    ->where('id', '!=', $principal->id)
                    ->whereNull('email_verified_at')
                    ->update(['email_verified_at' => $principal->email_verified_at]);
            }
        });
    }

    public function down(): void
    {
        // Backfill de datos: no se revierte (los nuevos heredan al crearse).
    }
};
