<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Group;
use Illuminate\Http\JsonResponse;

/**
 * Categorías del hub inicial del cliente para la app móvil.
 *
 * Espeja el dorso de las tarjetas del inicio web
 * (dashboard/sections/inicio-cliente.blade.php): mismos grupos activos,
 * mismos subgrupos y mismo reparto por módulo (Mercado/Comercio/
 * Gastronomía -> comida, Hogar/Bienestar -> servicio, con fallback a
 * todas si un lado queda vacío). Solo lectura y sin permiso de página:
 * es exactamente lo que el panel web ya muestra a cualquier usuario
 * con dashboard.
 */
class HomeCategoriesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $groups = Group::active()
            ->with(['module', 'subgroups'])
            ->orderBy('id')
            ->get();

        $food = collect();
        $home = collect();

        foreach ($groups as $group) {
            $module = strtolower(trim((string) ($group->module?->description ?? '')));
            $names = $group->subgroups->pluck('description')->filter()->values();

            if (str_contains($module, 'mercado') || str_contains($module, 'comercio') || str_contains($module, 'gastronom')) {
                $food = $food->concat($names);
            } elseif (str_contains($module, 'hogar') || str_contains($module, 'bienestar')) {
                $home = $home->concat($names);
            }
        }

        $food = $food->unique()->values();
        $home = $home->unique()->values();

        if ($food->isEmpty() || $home->isEmpty()) {
            $all = collect();
            foreach ($groups as $group) {
                $all = $all->concat($group->subgroups->pluck('description'));
            }
            $all = $all->filter()->unique()->values();
            if ($food->isEmpty()) {
                $food = $all;
            }
            if ($home->isEmpty()) {
                $home = $all;
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'food' => $food->all(),
                'home' => $home->all(),
            ],
        ]);
    }
}
