<?php

namespace App\Support;

use App\Models\Group;
use App\Models\Provider;
use App\Models\ServiceType;
use App\Models\SubGroup;

/**
 * Tipos de servicio por defecto del prestador de Hogar.
 *
 * Cuando un prestador de Hogar elige por primera vez una categoria de su
 * modulo (Hogar), los tres tipos de servicio canonicos (Urgencias 24/7,
 * Cita programada y Presupuesto) quedan activados de una: asi el prestador
 * ya puede recibir ordenes de las tres modalidades sin tener que tildar
 * nada a mano.
 *
 * Reglas:
 * - Solo aplica a prestadores con categorias del modulo Hogar.
 * - No pisa una eleccion previa: si el prestador ya tiene al menos un tipo
 *   de servicio configurado, no se toca nada.
 * - Usa los tipos de servicio ACTIVOS del catalogo (codigos canonicos
 *   EMERGENCY, SCHEDULED, QUOTE en orden de sort_order).
 */
class ServiceTypeDefaults
{
    /**
     * El grupo pertenece al modulo Hogar (misma regla que el frontend).
     */
    public static function isHogarGroup(?Group $group): bool
    {
        if (! $group) {
            return false;
        }

        $module = mb_strtoupper(trim((string) ($group->module?->description ?? '')));
        if (str_contains($module, 'HOGAR')) {
            return true;
        }

        $description = mb_strtolower(trim((string) $group->description));
        $description = (string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $description);

        return in_array($description, ['hogar', 'servicios del hogar & bienestar'], true);
    }

    /**
     * El prestador ya ofrece categorias del modulo Hogar.
     */
    public static function isHogarProvider(?Provider $provider): bool
    {
        if (! $provider) {
            return false;
        }

        $groups = $provider->subgroups()
            ->with('group.module')
            ->get()
            ->map(fn (SubGroup $subgroup) => $subgroup->group)
            ->filter();

        foreach ($groups as $group) {
            if (self::isHogarGroup($group)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Activa los tipos de servicio por defecto del prestador de Hogar.
     *
     * @return bool true si se activaron los tipos por defecto.
     */
    public static function apply(Provider $provider): bool
    {
        // El prestador ya configuro sus tipos: no se pisa su eleccion.
        if ($provider->serviceTypes()->exists()) {
            return false;
        }

        if (! self::isHogarProvider($provider)) {
            return false;
        }

        $typeIds = ServiceType::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if (! $typeIds) {
            return false;
        }

        $provider->serviceTypes()->syncWithoutDetaching($typeIds);

        return true;
    }
}