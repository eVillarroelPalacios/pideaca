<?php
/**
 * DIAGNOSTICO SOLO LECTURA - produccion (Plesk -> tinker).
 *
 * Revisa el estado de un prestador de Hogar sin modificar nada:
 *  - subgrupos y sus grupos/modulos
 *  - permiso de pagina 'ordenes-servicio'
 *  - tipos de servicio activados (provider_service_types)
 *  - billetera + Mercado Pago
 *
 * Uso: php artisan tinker --execute="require '/home/.../diagnostico-hogar.php';"
 * (o pegar el cuerpo dentro de tinker)
 */

use App\Models\Provider;
use App\Models\ServiceType;
use App\Models\User;

// Fuera de tinker: se carga el framework (para probar en local).
if (! class_exists(User::class, false)) {
    $base = getenv('PIDEAKA_BASE') ?: 'C:/xampp/htdocs/pideaca';
    require $base . '/vendor/autoload.php';
    $app = require $base . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

function diagnosticoPrestador(string $email): void
{
    $user = User::where('email', $email)->first();

    if (! $user) {
        echo "NO EXISTE el usuario {$email}\n";
        return;
    }

    $provider = $user->provider;

    echo "=== {$email} (user_id={$user->id}) ===\n";

    if (! $provider) {
        echo "SIN PROVEEDOR\n";
        return;
    }

    echo "provider_id={$provider->id} nombre='{$provider->business_name}' activo=" . ($provider->is_active ? 'si' : 'no') . "\n";

    echo "-- subgrupos --\n";
    $subs = $provider->subgroups()->with('group.module')->get();
    if ($subs->isEmpty()) {
        echo "  (ninguno)\n";
    }
    foreach ($subs as $s) {
        $modulo = $s->group?->module?->description ?? '(sin modulo)';
        echo "  subgrupo {$s->id} '{$s->description}' | grupo '{$s->group?->description}' | modulo '{$modulo}'\n";
    }

    echo "-- permiso de pagina --\n";
    $tiene = $user->hasPageUrl('ordenes-servicio');
    echo "  ordenes-servicio: " . ($tiene ? 'SI' : 'NO (hace falta asignarlo)') . "\n";

    echo "-- tipos de servicio activados --\n";
    $tipos = $provider->serviceTypes()->get();
    if ($tipos->isEmpty()) {
        echo "  (ninguno) -> la tarjeta del cliente sale SIN botones\n";
    }
    foreach ($tipos as $t) {
        echo "  {$t->code} ({$t->name})\n";
    }
    echo "  todos los tipos posibles: " . ServiceType::pluck('code')->implode(', ') . "\n";

    echo "-- cobros --\n";
    echo "  billetera activa: " . (\App\Services\PayoutAccountService::canOperate($user) ? 'si' : 'NO') . "\n";
    echo "  mercado pago: " . (\App\Services\PayoutAccountService::mpConnected($user) ? 'si' : 'NO') . "\n";
    echo "  puede recibir solicitudes: " . (\App\Services\PayoutAccountService::canReceiveRequests($user) ? 'si' : 'NO') . "\n";
    echo "\n";
}

// Cambiar el email por el del prestador a revisar.
diagnosticoPrestador('plomeria@express.com');
