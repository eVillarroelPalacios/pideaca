<?php

namespace App\Support;

use App\Models\Provider;

/**
 * Clasifica al comercio del prestador por sus categorias.
 *
 * "Repartidores de confianza" (y todo el flujo de despacho con
 * repartidores) solo tiene sentido para comercios con delivery
 * (grupo Comercio). Un prestador de Hogar no debe ver esa seccion.
 *
 * Regla conservadora para no romper nada existente:
 * - Sin provider o sin categorias elegidas => true (se mantiene visible,
 *   igual que antes de este cambio).
 * - Con categorias => true solo si alguna es del grupo Comercio.
 */
class ProviderCommerce
{
    public static function isComercio(?Provider $provider): bool
    {
        if (! $provider) {
            return true;
        }

        $groups = $provider->subgroups()
            ->with('group')
            ->get()
            ->map(fn ($s) => mb_strtolower(trim((string) ($s->group?->description ?? ''))))
            ->filter()
            ->unique()
            ->values();

        if ($groups->isEmpty()) {
            return true;
        }

        // Prefijo y no igualdad exacta: cubre 'Comercio', 'Comercio & ...', etc.
        return $groups->contains(fn (string $g) => str_starts_with($g, 'comercio'));
    }

    /**
     * ¿El prestador pertenece al modulo Hogar? Un prestador puede ser mixto
     * (Hogar + Comercio): en ese caso sigue siendo prestador de Hogar y
     * conserva sus herramientas (servicios, promociones, etc.).
     */
    public static function isHogar(?Provider $provider): bool
    {
        if (! $provider) {
            return false;
        }

        $modules = $provider->subgroups()
            ->with('group.module')
            ->get()
            ->map(fn ($s) => mb_strtoupper(trim((string) ($s->group?->module?->description ?? ''))))
            ->filter()
            ->unique();

        return $modules->contains(fn (string $m) => str_contains($m, 'HOGAR'));
    }

    /**
     * ¿El prestador puede usar las herramientas de Hogar (servicios,
     * promociones, etc.)? Los puros de Hogar, y tambien los mixtos que
     * tienen ademas alguna categoria de Comercio.
     */
    public static function hasHogarTools(?Provider $provider): bool
    {
        if (! $provider) {
            return false;
        }

        return ! self::isComercio($provider) || self::isHogar($provider);
    }
}
