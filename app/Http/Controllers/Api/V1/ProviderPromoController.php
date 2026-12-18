<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProviderPromo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Mis promociones" del prestador en la app (espejo móvil).
 * Solo el dueño del comercio (cuenta principal) o un Admin.
 */
class ProviderPromoController extends Controller
{
    private function providerOrFail(Request $request): \App\Models\Provider
    {
        $user = $request->user();

        if (! $user) {
            abort(response()->json(['success' => false, 'message' => 'No autenticado.'], 401));
        }

        $provider = $user->provider;

        if (! $provider || ((int) $provider->user_id !== (int) $user->id && ! $user->isAdmin())) {
            abort(response()->json(['success' => false, 'message' => 'No tenés un comercio asociado.'], 403));
        }

        if (! $user->isAdmin() && (! $user->typeUser || $user->typeUser->description !== 'Prestador')) {
            abort(response()->json(['success' => false, 'message' => 'Solo los prestadores pueden gestionar promociones.'], 403));
        }

        if (! $user->isAdmin() && ! $user->isAccountPrincipal()) {
            abort(response()->json(['success' => false, 'message' => 'La configuración la administra el usuario principal.'], 403));
        }

        // Mis Promociones es para prestadores de Hogar (tambien los mixtos
        // Hogar + Comercio). Solo los comercios puros quedan afuera.
        if (! $user->isAdmin() && ! \App\Support\ProviderCommerce::hasHogarTools($provider)) {
            abort(response()->json(['success' => false, 'message' => 'Las promociones son solo para prestadores de Hogar.'], 403));
        }

        return $provider;
    }

    public function index(Request $request): JsonResponse
    {
        $provider = $this->providerOrFail($request);

        return response()->json([
            'success' => true,
            'promos' => $provider->promos()->latest('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $provider = $this->providerOrFail($request);

        $data = ProviderPromo::normalize($request->validate(ProviderPromo::rules()));

        $promo = $provider->promos()->create($data);

        return response()->json([
            'success' => true,
            'message' => 'Promoción creada.',
            'promo' => $promo->fresh(),
        ], 201);
    }

    public function update(Request $request, ProviderPromo $promo): JsonResponse
    {
        $provider = $this->providerOrFail($request);
        $user = $request->user();

        if ((int) $promo->provider_id !== (int) $provider->id && ! $user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'No tenés acceso a esta promoción.'], 403);
        }

        $data = ProviderPromo::normalize($request->validate(ProviderPromo::rules()));

        $promo->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Promoción actualizada.',
            'promo' => $promo->fresh(),
        ]);
    }

    public function destroy(Request $request, ProviderPromo $promo): JsonResponse
    {
        $provider = $this->providerOrFail($request);
        $user = $request->user();

        if ((int) $promo->provider_id !== (int) $provider->id && ! $user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'No tenés acceso a esta promoción.'], 403);
        }

        $promo->delete();

        return response()->json(['success' => true, 'message' => 'Promoción eliminada.']);
    }
}
