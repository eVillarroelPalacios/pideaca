<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\InteractsWithServiceChat;
use App\Http\Controllers\Controller;
use App\Models\ServiceOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat del trabajo (Modulo B) desde la app movil.
 *
 * Mismo espejo que la web: el cliente habla con el prestador de su orden y
 * el prestador con el cliente.
 */
class ServiceChatController extends Controller
{
    use InteractsWithServiceChat;

    /**
     * GET /api/mobile/v1/service-orders/{serviceOrder}/messages
     * GET /api/mobile/v1/provider/service-orders/{serviceOrder}/messages
     */
    public function index(Request $request, ServiceOrder $serviceOrder): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        return $this->chatMessages($serviceOrder, $user);
    }

    /**
     * POST /api/mobile/v1/service-orders/{serviceOrder}/messages
     * POST /api/mobile/v1/provider/service-orders/{serviceOrder}/messages
     */
    public function store(Request $request, ServiceOrder $serviceOrder): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        return $this->chatSend($request, $serviceOrder, $user);
    }

    /**
     * POST /api/mobile/v1/service-orders/{serviceOrder}/messages/read
     * POST /api/mobile/v1/provider/service-orders/{serviceOrder}/messages/read
     */
    public function read(Request $request, ServiceOrder $serviceOrder): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        return $this->chatMarkRead($serviceOrder, $user);
    }
}
