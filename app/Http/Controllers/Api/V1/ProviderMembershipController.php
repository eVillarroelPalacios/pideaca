<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MembershipInvoice;
use App\Models\MembershipSubscription;
use App\Services\MembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * "Mis Pagos" del prestador del Hogar en la app (espejo móvil, lectura).
 */
class ProviderMembershipController extends Controller
{
    private function providerOrFail(Request $request): \App\Models\Provider
    {
        $user = $request->user();

        if (! $user) {
            abort(response()->json(['success' => false, 'message' => 'No autenticado.'], 401));
        }

        $provider = $user->provider;

        if (! $provider || ((int) $provider->user_id !== (int) $user->id && ! $user->isAdmin())) {
            throw ValidationException::withMessages(['provider' => 'No tenés un comercio asociado.']);
        }

        if (! $user->isAdmin() && (! $user->typeUser || $user->typeUser->description !== 'Prestador')) {
            throw ValidationException::withMessages(['provider' => 'Solo los prestadores pueden ver sus pagos.']);
        }

        if (! $user->isAdmin() && ! $user->isAccountPrincipal()) {
            throw ValidationException::withMessages(['provider' => 'Esta información la ve el usuario principal de la cuenta.']);
        }

        if (! $user->isAdmin() && \App\Support\ProviderCommerce::isComercio($provider)) {
            throw ValidationException::withMessages(['provider' => 'Esta sección es para prestadores de Hogar.']);
        }

        return $provider;
    }

    public function show(Request $request): JsonResponse
    {
        try {
            $provider = $this->providerOrFail($request);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Sin acceso.',
            ], 403);
        }

        $user = $request->user();
        $userId = (int) $provider->user_id;

        $subscription = MembershipSubscription::with('plan:id,name,price,currency,billing_days,grace_days')
            ->where('user_id', $userId)
            ->latest('id')
            ->first();

        $invoices = MembershipInvoice::with('plan:id,name')
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $overdue = $invoices->where('status', MembershipInvoice::STATUS_OVERDUE)->sum(fn ($i) => (float) $i->amount);
        $pending = $invoices->where('status', MembershipInvoice::STATUS_PENDING)->sum(fn ($i) => (float) $i->amount);

        return response()->json([
            'success' => true,
            'subscription' => $subscription,
            'invoices' => $invoices,
            'account' => [
                'status' => $overdue > 0 ? 'overdue' : ($pending > 0 ? 'pending' : 'ok'),
                'debt' => round($overdue + $pending, 2),
                'suspended' => MembershipService::isSuspended($user),
            ],
        ]);
    }
}
