<?php

namespace App\Http\Controllers;

use App\Models\DriverWallet;
use App\Models\DriverWithdrawalRequest;
use App\Models\Order;
use App\Models\ProviderDriver;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\DriverWalletService;
use App\Services\PayoutAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeliveryOrderController extends Controller
{
    /**
     * Estadísticas del panel del repartidor. Compartida entre el acceso
     * directo (/dashboard/repartidor) y la vista incluida dentro del
     * dashboard, que arma las secciones sin pasar variables extra.
     */
    public static function driverStats($user): array
    {
        // Ganancias del día: créditos acreditados en la billetera hoy.
        // Se desglosan en tarifa base y propinas para el KPI del panel.
        $todayCredits = WalletTransaction::where('user_id', $user->id)
            ->where('type', 'credit')
            ->where('status', 'completed')
            ->whereDate('created_at', now()->toDateString())
            ->get();

        $earningsToday = (float) $todayCredits->sum('amount');
        $tipsToday = (float) $todayCredits
            ->filter(fn ($t) => preg_match('/propina|tip/i', (string) $t->description))
            ->sum('amount');
        $baseToday = $earningsToday - $tipsToday;

        // Entregas completadas por este repartidor.
        $completed = (int) Order::where('driver_id', $user->id)
            ->where('status', Order::STATUS_DELIVERED)
            ->count();

        // Entregas realizadas durante la jornada de hoy (meta del día).
        $deliveredToday = (int) Order::where('driver_id', $user->id)
            ->where('status', Order::STATUS_DELIVERED)
            ->whereDate('updated_at', now()->toDateString())
            ->count();

        // Aceptación: pedidos asignados que terminaron entregados.
        $assigned = (int) Order::where('driver_id', $user->id)->count();
        $acceptance = $assigned > 0 ? round(($completed / $assigned) * 100) : null;

        // Calificación promedio recibida como repartidor.
        $ratingRow = DB::table('order_ratings')
            ->where('ratee_id', $user->id)
            ->selectRaw('AVG(stars) as avg_stars, COUNT(*) as total')
            ->first();
        $rating = $ratingRow && $ratingRow->total > 0 ? round((float) $ratingRow->avg_stars, 1) : null;

        $wallet = DriverWallet::where('user_id', $user->id)->first();

        return [
            'earningsToday' => $earningsToday,
            'baseToday' => $baseToday,
            'tipsToday' => $tipsToday,
            'completed' => $completed,
            'deliveredToday' => $deliveredToday,
            'acceptance' => $acceptance,
            'rating' => $rating,
            'ratingCount' => $ratingRow->total ?? 0,
            'walletBalance' => (float) ($wallet->balance ?? 0),
        ];
    }

    /**
     * Vista principal para la sección de repartidores dentro del dashboard.
     * Prepara las estadísticas del panel (ganancias, entregas, aceptación y
     * calificación) junto al usuario logueado.
     *
     * La sección vive dentro del dashboard unificado (mismo patrón que
     * "Ordenes y Gestion"), así que la URL directa deja ese dashboard abierto
     * en la sección del repartidor en vez de servir la plantilla a medias.
     */
    public function index()
    {
        if (! Auth::check()) {
            // La ruta ya va con middleware "auth"; si igual llega un invitado,
            // se manda al home (no existe GET /login en esta app).
            return redirect('/');
        }

        if (! Auth::user()->hasPageUrl('repartidor')) {
            return redirect()->route('dashboard');
        }

        return redirect()->route('dashboard', ['section' => 'repartidor']);
    }

    /**
     * Actualiza el tipo de vehiculo (y opcionalmente la patente) del
     * repartidor autenticado. Se usa tanto desde la Terminal Central de
     * Repartos como desde "Datos del Vehiculo" en el perfil.
     */
    public function updateVehicle(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user()->loadMissing('typeUser');

        if (! $user->isDriver()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Solo los repartidores pueden actualizar su vehículo.',
            ], 403);
        }

        $data = $request->validate([
            'vehicle_type' => ['required', 'string', Rule::in(array_keys(User::VEHICLE_TYPES))],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
        ]);

        $attributes = [
            'vehicle_type' => $data['vehicle_type'],
        ];

        // La patente es opcional: solo se pisa si el formulario la envio.
        if ($request->exists('vehicle_plate')) {
            $plate = trim((string) $request->input('vehicle_plate'));

            $attributes['vehicle_plate'] = $plate !== '' ? mb_strtoupper($plate) : null;
        }

        $user->update($attributes);

        return response()->json([
            'status' => 'success',
            'vehicle_type' => $user->vehicle_type,
            'vehicle_plate' => $user->vehicle_plate,
            'label' => $user->vehicleTypeLabel(),
            'message' => 'Vehículo actualizado correctamente.',
        ]);
    }

    /**
     * Pedidos ya asignados al repartidor logueado (pestana "En curso").
     * Trae comercio, direccion de retiro, cliente y su contacto para poder
     * armar la tarjeta con el itinerario completo.
     */
    public function myOrders(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $orders = Order::with([
            // user_id hace falta en el select: sin él provider.user (y por lo
            // tanto la direccion de retiro del comercio) llega siempre null.
            'provider:id,user_id,business_name,phone,zone',
            'provider.user:id,name,phone',
            'provider.user.primaryAddress',
            'provider.user.primaryAddress.region',
            'provider.user.primaryAddress.province',
            'address',
            'address.region',
            'address.province',
            'address.department',
            'address.country',
            'user:id,name,phone',
        ])
            ->where('driver_id', Auth::id())
            ->whereIn('delivery_status', ['assigned', 'picked_up', 'on_the_way'])
            ->latest()
            ->get();

        // El PIN solo sirve para que el repartidor lo verifique con el cliente:
        // no viaja en la respuesta, solo un flag para mostrar/ocultar el campo.
        $orders->each(function (Order $order) {
            $order->setAttribute('has_delivery_pin', (bool) $order->delivery_pin);
            $order->makeHidden(['delivery_pin']);
        });

        return response()->json([
            'success' => true,
            'orders' => $orders,
        ]);
    }

    /**
     * Marca el pedido como retirado en el comercio: paso 1 -> paso 2 del
     * indicador "En retiro / En entrega / Entregado".
     */
    public function markPickedUp(Request $request, Order $order)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        if ((int) $order->driver_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés asignado este pedido.',
            ], 403);
        }

        if ($order->delivery_status !== 'assigned') {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido ya fue retirado.',
            ], 422);
        }

        if ($order->requiresVerifiedPayment() && ! $order->hasVerifiedCharge()) {
            return response()->json([
                'success' => false,
                'message' => 'El pago aún no está acreditado. Verificá el pago antes de continuar.',
            ], 422);
        }

        DB::transaction(function () use ($order) {
            $order->update(['delivery_status' => 'picked_up']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Pedido retirado. Ahora entregalo al cliente.',
            'order' => $order->fresh(),
        ]);
    }

    /**
     * Lista los pedidos disponibles para el repartidor.
     * Debe mostrar pedidos con envío por repartidor que aún no tengan conductor asignado.
     *
     * Si el comercio tiene activa la opción de repartidores de confianza, el
     * pedido solo se muestra a los repartidores activos de su lista (o a todo
     * el pool cuando el comercio lo liberó manualmente). No hay timer ni
     * liberación automática: el pedido espera a la lista del comercio.
     */
    public function availableOrders(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        $orders = Order::with([
            'provider:id,business_name,phone,zone',
            'address:id,street,number,floor_apartment,postal_code,notes',
        ])
            ->where(function ($q) {
                $q->where('delivery_type', 'platform')
                    ->orWhere('delivery_type', 'delivery')
                    ->orWhereNull('delivery_type');
            })
            ->where(function ($q) {
                $q->whereNull('driver_id')
                    ->orWhere('driver_id', 0);
            })
            ->where(function ($q) {
                $q->whereNull('delivery_status')
                    ->orWhereIn('delivery_status', ['pending', 'assigned']);
            })
            ->where(function ($q) {
                $q->whereIn('status', [
                    'in_preparation',
                    'preparing',
                    'preparation',
                    'on_the_way',
                    'ready',
                    'ready_for_delivery',
                    'pending',
                    'confirmed',
                ])
                    ->orWhereRaw('LOWER(status) LIKE ?', ['%prepar%'])
                    ->orWhereRaw('LOWER(status) LIKE ?', ['%ready%']);
            })
            ->where(function ($q) use ($user) {
                // Visible para todos: pedido liberado manualmente al pool o
                // comercio sin la modalidad de confianza activa.
                $q->whereNotNull('orders.released_to_pool_at')
                    ->orWhereDoesntHave('provider', fn ($provider) => $provider
                        ->where('trusted_drivers_enabled', true))
                    // Modalidad cerrada: solo los repartidores de la lista.
                    ->orWhereHas('provider', function ($provider) use ($user) {
                        $provider->where('trusted_drivers_enabled', true)
                            ->whereHas('providerDrivers', fn ($trusted) => $trusted
                                ->where('user_id', $user->id)
                                ->where('status', 'active'));
                    });
            })
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'orders' => $orders,
        ]);
    }

    /**
     * Permite al repartidor logueado tomar/asignarse un pedido disponible.
     */
    public function takeOrder(Request $request, Order $order)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        // Sin billetera + MP conectado el repartidor no opera.
        if ($user->isDriver() && ! PayoutAccountService::readyToOperate($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Para operar necesitás tener tu billetera registrada y tu cuenta de Mercado Pago conectada.',
            ], 403);
        }

        $hasDriver = ! empty($order->driver_id);
        $deliveryType = $order->delivery_type;
        $deliveryOk = $deliveryType === 'platform' || $deliveryType === 'delivery' || $deliveryType === null;
        $statusOk = true;
        if (! is_null($order->delivery_status)) {
            $statusOk = in_array($order->delivery_status, ['pending', 'assigned'], true);
        }
        if (! $deliveryOk || $hasDriver || ! $statusOk) {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido ya no está disponible para tomar.',
            ], 422);
        }

        if (! $this->driverCanTakeTrustedOrder($order, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido está reservado para los repartidores de confianza del comercio.',
            ], 403);
        }

        $assigned = DB::transaction(function () use ($order, $user) {
            // Bloqueo pesimista: evita que dos repartidores tomen el mismo
            // pedido y revalida la restriccion de confianza con datos frescos.
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            if (! $locked || ! empty($locked->driver_id)) {
                return false;
            }

            if (! is_null($locked->delivery_status)
                && ! in_array($locked->delivery_status, ['pending', 'assigned'], true)) {
                return false;
            }

            if (! $this->driverCanTakeTrustedOrder($locked, $user)) {
                return false;
            }

            $locked->update([
                'driver_id' => $user->id,
                'delivery_status' => 'assigned',
            ]);

            return true;
        });

        if (! $assigned) {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido ya no está disponible para tomar.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pedido asignado correctamente.',
            'order' => $order->fresh()->load(['provider:id,business_name,phone,zone', 'address', 'driver:id,name,phone']),
        ]);
    }

    /**
     * Restriccion de despacho por repartidores de confianza.
     *
     * No hay fallback por tiempo: si el comercio activo la modalidad, el
     * pedido solo lo pueden tomar los repartidores activos de su lista hasta
     * que el comercio lo libere manualmente al pool general.
     */
    private function driverCanTakeTrustedOrder(Order $order, User $user): bool
    {
        if ($order->isReleasedToPool()) {
            return true;
        }

        $provider = $order->relationLoaded('provider')
            ? $order->provider
            : $order->provider()->first();

        if (! $provider || ! $provider->trusted_drivers_enabled) {
            return true;
        }

        return ProviderDriver::query()
            ->where('provider_id', $provider->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Confirma la entrega exitosa del pedido validando el PIN de entrega.
     * Actualiza la orden a 'delivered' y acredita la tarifa en la billetera del repartidor.
     */
    public function confirmDelivery(Request $request, Order $order)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        if ((int) $order->driver_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés asignado este pedido.',
            ], 403);
        }

        if ($order->delivery_status === 'delivered') {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido ya fue entregado.',
            ], 422);
        }

        if ($order->requiresVerifiedPayment() && ! $order->hasVerifiedCharge()) {
            return response()->json([
                'success' => false,
                'message' => 'El pago aún no está acreditado. Verificá el pago antes de continuar.',
            ], 422);
        }

        $data = $request->validate([
            'delivery_pin' => ['required', 'string'],
        ]);

        if ($order->delivery_pin && trim($order->delivery_pin) !== trim($data['delivery_pin'])) {
            // Antifraude aditivo: cuenta intentos sin bloquear (el PIN correcto
            // sigue funcionando). A los 3 se registra para revisión.
            $order->increment('delivery_pin_attempts');
            $attempts = (int) $order->fresh()->delivery_pin_attempts;

            if ($attempts >= 3) {
                \Illuminate\Support\Facades\Log::warning('PIN con 3+ intentos fallidos', [
                    'order_id' => $order->id,
                    'driver_id' => $user->id,
                    'attempts' => $attempts,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $attempts >= 3
                    ? 'El PIN es incorrecto. Se marcó para revisión: pedile al cliente que genere uno nuevo.'
                    : 'El PIN de entrega es incorrecto.',
            ], 422);
        }

        DB::transaction(function () use ($order, $user) {
            $order->update([
                'delivery_status' => 'delivered',
                'status' => Order::STATUS_DELIVERED,
                'delivery_pin_attempts' => 0,
            ]);

            $fee = (float) ($order->delivery_fee > 0 ? $order->delivery_fee : 500.00); // Tarifa base por defecto

            $wallet = DriverWallet::firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0, 'pending_balance' => 0]
            );

            $wallet->balance += $fee;
            $wallet->save();

            WalletTransaction::create([
                'user_id' => $user->id,
                'order_id' => $order->id,
                'amount' => $fee,
                'type' => 'credit',
                'status' => 'completed',
                'description' => 'Pago por entrega de pedido #' . $order->order_number,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => '¡Entrega confirmada con éxito! Se han acreditado los fondos en tu billetera.',
            'order' => $order->fresh(['driver:id,name,phone']),
            'wallet' => DriverWallet::where('user_id', $user->id)->first(),
        ]);
    }

    /**
     * Reporte del repartidor: metricas de ganancias, entregas y el historial
     * de viajes entregados. La vista incluye impresion directa a PDF.
     */
    public function reportes()
    {
        if (! Auth::check()) {
            return redirect('/');
        }

        $user = Auth::user();

        if (! $user->hasPageUrl('repartidor')) {
            return redirect()->route('dashboard');
        }

        $stats = self::driverStats($user);

        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $monthCredits = WalletTransaction::where('user_id', $user->id)
            ->where('type', 'credit')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->get();

        $earningsMonth = (float) $monthCredits->sum('amount');
        $tipsMonth = (float) $monthCredits
            ->filter(fn ($t) => preg_match('/propina|tip/i', (string) $t->description))
            ->sum('amount');

        $totalEarnings = (float) WalletTransaction::where('user_id', $user->id)
            ->where('type', 'credit')
            ->where('status', 'completed')
            ->sum('amount');

        $orders = Order::with('provider:id,business_name')
            ->where('driver_id', $user->id)
            ->where('status', Order::STATUS_DELIVERED)
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();

        $tripsMonth = (int) Order::where('driver_id', $user->id)
            ->where('status', Order::STATUS_DELIVERED)
            ->whereBetween('updated_at', [$monthStart, $monthEnd])
            ->count();

        $wallet = DriverWallet::where('user_id', $user->id)->first();
        $withdrawals = DriverWithdrawalRequest::where('user_id', $user->id)
            ->latest()
            ->limit(20)
            ->get();

        return view('repartidor.reportes', [
            'user' => $user,
            'stats' => $stats,
            'orders' => $orders,
            'earningsMonth' => $earningsMonth,
            'tipsMonth' => $tipsMonth,
            'totalEarnings' => $totalEarnings,
            'tripsMonth' => $tripsMonth,
            'walletBalance' => (float) ($wallet->balance ?? 0),
            'minWithdrawal' => (float) config('fastdelivery.min_withdrawal', 1000),
            'withdrawals' => $withdrawals,
        ]);
    }

    /**
     * Historial de retiros del repartidor + saldo disponible.
     * GET /api/v1/delivery/wallet/withdrawals
     */
    public function withdrawals()
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'message' => 'No autenticado'], 401);
        }

        $user = Auth::user();
        $wallet = DriverWallet::where('user_id', $user->id)->first();

        $requests = DriverWithdrawalRequest::where('user_id', $user->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (DriverWithdrawalRequest $request) => $this->withdrawalPayload($request));

        return response()->json([
            'success' => true,
            'balance' => (float) ($wallet->balance ?? 0),
            'pending_balance' => (float) ($wallet->pending_balance ?? 0),
            'min_withdrawal' => (float) config('fastdelivery.min_withdrawal', 1000),
            'withdrawals' => $requests,
        ]);
    }

    /**
     * Solicita un retiro de saldo. El monto se congela en el acto y queda
     * pendiente hasta que el admin lo aprueba.
     * POST /api/v1/delivery/wallet/withdraw
     */
    public function requestWithdrawal(Request $request, DriverWalletService $walletService)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'message' => 'No autenticado'], 401);
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $withdrawal = $walletService->requestWithdrawal(
                Auth::user(),
                (float) $data['amount'],
                $data['method'] ?? null,
                $data['notes'] ?? null
            );
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'No se pudo procesar el retiro.',
                'errors' => $e->errors(),
            ], 422);
        }

        $wallet = DriverWallet::where('user_id', Auth::id())->first();

        return response()->json([
            'success' => true,
            'message' => 'Solicitud de retiro enviada. Queda pendiente de aprobación.',
            'withdrawal' => $this->withdrawalPayload($withdrawal),
            'balance' => (float) ($wallet->balance ?? 0),
        ], 201);
    }

    private function withdrawalPayload(DriverWithdrawalRequest $request): array
    {
        return [
            'id' => $request->id,
            'amount' => (float) $request->amount,
            'status' => $request->status,
            'method' => $request->method,
            'reference' => $request->reference,
            'notes' => $request->notes,
            'created_at' => $request->created_at?->toIso8601String(),
            'reviewed_at' => $request->reviewed_at?->toIso8601String(),
        ];
    }
}
