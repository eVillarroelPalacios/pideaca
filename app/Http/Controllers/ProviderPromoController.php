<?php

namespace App\Http\Controllers;

use App\Models\ProviderPromo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * "Mis promociones" del prestador (Fase A: gestión + exhibición).
 * Solo el dueño del comercio (cuenta principal) o un Admin.
 * No toca dinero: las promos son informativas hasta la Fase B.
 */
class ProviderPromoController extends Controller
{
    private function providerOrFail(): \App\Models\Provider
    {
        $user = Auth::user();

        if (! $user) {
            abort(response()->json(['error' => 'No autenticado'], 401));
        }

        $provider = $user->provider;

        if (! $provider || ((int) $provider->user_id !== (int) $user->id && ! $user->isAdmin())) {
            throw ValidationException::withMessages(['provider' => 'No tenés un comercio asociado.']);
        }

        if (! $user->isAdmin() && (! $user->typeUser || $user->typeUser->description !== 'Prestador')) {
            throw ValidationException::withMessages(['provider' => 'Solo los prestadores pueden gestionar promociones.']);
        }

        if (! $user->isAdmin() && ! $user->isAccountPrincipal()) {
            throw ValidationException::withMessages(['provider' => 'La configuración la administra el usuario principal de la cuenta.']);
        }

        // Mis Promociones es para prestadores de Hogar (tambien los mixtos
        // Hogar + Comercio). Solo los comercios puros quedan afuera.
        if (! $user->isAdmin() && ! \App\Support\ProviderCommerce::hasHogarTools($provider)) {
            throw ValidationException::withMessages(['provider' => 'Las promociones son solo para prestadores de Hogar.']);
        }

        return $provider;
    }

    public function index()
    {
        $provider = $this->providerOrFail();

        return response()->json([
            'success' => true,
            'promos' => $provider->promos()->latest('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $provider = $this->providerOrFail();

        $data = ProviderPromo::normalize($request->validate(ProviderPromo::rules()));

        $promo = $provider->promos()->create($data);

        return response()->json([
            'success' => true,
            'message' => 'Promoción creada.',
            'promo' => $promo->fresh(),
        ], 201);
    }

    public function update(Request $request, ProviderPromo $promo)
    {
        $provider = $this->providerOrFail();

        if ((int) $promo->provider_id !== (int) $provider->id && ! Auth::user()->isAdmin()) {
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

    public function destroy(ProviderPromo $promo)
    {
        $provider = $this->providerOrFail();

        if ((int) $promo->provider_id !== (int) $provider->id && ! Auth::user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'No tenés acceso a esta promoción.'], 403);
        }

        $promo->delete();

        return response()->json(['success' => true, 'message' => 'Promoción eliminada.']);
    }
}
