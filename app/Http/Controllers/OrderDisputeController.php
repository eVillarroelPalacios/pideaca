<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderDispute;
use App\Services\OrderDisputeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * PIN de entrega (comprador) + disputas "no me llegó".
 * Todo aditivo: no toca estados del pedido ni flujos existentes.
 */
class OrderDisputeController extends Controller
{
    /**
     * POST /api/orders/{order}/disputes — "Reportar problema" (comprador).
     */
    public function store(Request $request, Order $order, OrderDisputeService $disputes)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $dispute = $disputes->open($order, Auth::user(), $data['reason']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'No se pudo registrar el reclamo.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Recibimos tu reclamo. Un administrador lo va a revisar.',
            'dispute' => $dispute->fresh(),
        ], 201);
    }

    /**
     * POST /api/orders/{order}/delivery-pin/regenerate — "Generar nuevo PIN".
     */
    public function regeneratePin(Request $request, Order $order, OrderDisputeService $disputes)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        try {
            $fresh = $disputes->regeneratePin($order, Auth::user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'No se pudo generar el PIN.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Nuevo PIN generado. Mostráselo al repartidor.',
            'delivery_pin' => $fresh->delivery_pin,
        ]);
    }

    /**
     * GET /api/admin/disputes — bandeja del Admin (solo admin).
     */
    public function index(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if (! Auth::user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Sin permiso.'], 403);
        }

        $status = $request->query('status', 'open');

        $query = OrderDispute::with(['order:id,order_number,status,total,user_id,provider_id', 'reporter:id,name,email'])
            ->orderByDesc('id');

        if ($status !== 'all') {
            $query->where('status', $status === 'resolved' ? OrderDispute::STATUS_RESOLVED : OrderDispute::STATUS_OPEN);
        }

        return response()->json([
            'success' => true,
            'disputes' => $query->take(100)->get(),
        ]);
    }

    /**
     * POST /api/admin/disputes/{dispute}/resolve — mediar (solo admin).
     */
    public function resolve(Request $request, OrderDispute $dispute, OrderDisputeService $disputes)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if (! Auth::user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Sin permiso.'], 403);
        }

        $data = $request->validate([
            'resolution' => ['required', 'string', 'in:refunded,released,rejected'],
            'resolution_notes' => ['nullable', 'string', 'max:1000'],
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        try {
            $fresh = $disputes->resolve(
                $dispute,
                Auth::user(),
                $data['resolution'],
                $data['resolution_notes'] ?? null,
                isset($data['amount']) ? (float) $data['amount'] : null
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'No se pudo resolver.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Disputa resuelta.',
            'dispute' => $fresh,
        ]);
    }
}
