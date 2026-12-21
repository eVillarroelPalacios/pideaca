<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithServiceChat;
use App\Models\ServiceOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Chat del trabajo (Modulo B) desde el panel web.
 *
 * El cliente habla con el prestador de su orden y el prestador con el
 * cliente: son los mismos endpoints con el rol deducido de la orden.
 */
class ServiceChatController extends Controller
{
    use InteractsWithServiceChat;

    /**
     * GET /api/v1/customer/service-orders/{serviceOrder}/messages
     * GET /api/v1/provider/service-orders/{serviceOrder}/messages
     */
    public function index(ServiceOrder $serviceOrder): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado',
            ], 401);
        }

        return $this->chatMessages($serviceOrder, $user);
    }

    /**
     * POST /api/v1/customer/service-orders/{serviceOrder}/messages
     * POST /api/v1/provider/service-orders/{serviceOrder}/messages
     */
    public function store(Request $request, ServiceOrder $serviceOrder): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado',
            ], 401);
        }

        return $this->chatSend($request, $serviceOrder, $user);
    }

    /**
     * POST /api/v1/customer/service-orders/{serviceOrder}/messages/read
     * POST /api/v1/provider/service-orders/{serviceOrder}/messages/read
     */
    public function read(ServiceOrder $serviceOrder): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado',
            ], 401);
        }

        return $this->chatMarkRead($serviceOrder, $user);
    }
}
