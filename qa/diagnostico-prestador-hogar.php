<?php
/**
 * DIAGNOSTICO SOLO LECTURA - produccion (Plesk -> tinker).
 *
 * Revisa el estado de un prestador de Hogar sin modificar nada:
 *  - subgrupos y sus grupos/modulos
 *  - paginas asignadas (permisos) y si tiene 'ordenes-servicio'
 *  - tipos de servicio disponibles en el sistema y los activados por el prestador
 *  - billetera + Mercado Pago (puede recibir solicitudes?)
 *
 * Uso en produccion (Plesk -> tarea "Ejecutar un script PHP" con artisan):
 *   php artisan tinker --execute="require '/ruta/al/proyecto/qa/diagnostico-prestador-hogar.php';"
 *
 * Para revisar otro prestador: cambiar el email al final del archivo.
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

    echo "=== {$email} ===\n";

    if (! $user) {
        echo "NO EXISTE el usuario\n\n";
        return;
    }

    echo "user_id={$user->id} rol=" . ($user->typeUser?->description ?? '?') . "\n";

    $provider = $user->provider;

    if (! $provider) {
        echo "SIN PROVEEDOR\n\n";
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

    echo "-- paginas asignadas --\n";
    foreach ($user->pages()->orderBy('url')->get() as $p) {
        echo '  - ' . $p->url . "\n";
    }
    echo "  tiene 'ordenes-servicio' u 'ordenes-gestion': " . ($user->hasPageUrl('ordenes-servicio', 'ordenes-gestion') ? 'SI' : 'NO (hay que asignarsela)') . "\n";

    echo "-- tipos de servicio del sistema --\n";
    $todos = ServiceType::orderBy('sort_order')->get();
    if ($todos->isEmpty()) {
        echo "  (la tabla service_types esta VACIA: no hay tipos para activar)\n";
    }
    foreach ($todos as $t) {
        echo "  id={$t->id} {$t->code} '{$t->name}' activo=" . ($t->is_active ? 'si' : 'no') . "\n";
    }

    echo "-- tipos activados por el prestador --\n";
    $tipos = $provider->serviceTypes()->get();
    if ($tipos->isEmpty()) {
        echo "  (ninguno) -> la tarjeta del cliente sale SIN botones\n";
    }
    foreach ($tipos as $t) {
        echo "  {$t->code} ({$t->name})\n";
    }

    echo "-- cobros --\n";
    echo "  billetera activa: " . (\App\Services\PayoutAccountService::canOperate($user) ? 'si' : 'NO') . "\n";
    echo "  mercado pago: " . (\App\Services\PayoutAccountService::mpConnected($user) ? 'si' : 'NO') . "\n";
    echo "  puede recibir solicitudes: " . (\App\Services\PayoutAccountService::canReceiveRequests($user) ? 'si' : 'NO') . "\n";
    echo "\n";
}

// Cambiar el email por el del prestador a revisar.
diagnosticoPrestador('plomeria@express.com');
