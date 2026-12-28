<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Charge;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemOption;
use App\Models\OrderRating;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductVariant;
use App\Models\Provider;
use App\Services\DeliveryFeeCalculator;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly DeliveryFeeCalculator $deliveryFee
    ) {}

    /**
     * Pedidos recibidos por un comercio: alimenta la vista "Pedidos" del prestador.
     *
     * Solo el dueño del comercio puede verlos, y nunca se filtran pedidos
     * de otro comercio aunque se pida otro id. Soporta filtro por estado,
     * rango de fechas (date_from/date_to), pestaña (today/history) y
     * paginación (page via paginate + per_page).
     */
    public function index(Request $request, Provider $provider)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if ((int) $provider->user_id !== (int) Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés acceso a este comercio.',
            ], 403);
        }

        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', Order::STATUSES)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'tab' => ['nullable', 'string', 'in:today,history'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $status = $data['status'] ?? null;
        $tab = $data['tab'] ?? null;
        $search = trim((string) ($data['search'] ?? ''));

        // La sección "del día" no usa rango de fechas: solo el historial filtra por fecha.
        $dateFrom = $tab !== 'today' && ! empty($data['date_from']) ? Carbon::parse($data['date_from'])->startOfDay() : null;
        $dateTo = $tab !== 'today' && ! empty($data['date_to']) ? Carbon::parse($data['date_to'])->endOfDay() : null;

        $base = $provider->orders()
            ->with([
                // phone alimenta el botón de WhatsApp del rediseño.
                'user:id,name,email,phone',
                'items.options',
                'address:id,street,number,floor_apartment,postal_code,notes',
                'payments:id,order_id,provider,status,amount,created_at',
                'ratings',
                'driver:id,name,email,phone',
            ])
            ->when($status, fn ($query) => $query->withStatus($status))
            ->when($dateFrom, fn ($query) => $query->where('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($query) => $query->where('created_at', '<=', $dateTo))
            // Búsqueda libre: número de pedido o datos del cliente.
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like) {
                    $q->where('order_number', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like));
                });
            });

        // Contadores de las dos pestañas (hoy / historial) con los mismos filtros.
        // pending / in_preparation son los indicadores del panel: sin filtros,
        // para que el comercio siempre vea su carga real de trabajo.
        $counts = [
            'today' => (clone $base)->whereDate('created_at', today())->count(),
            'history' => (clone $base)->whereDate('created_at', '<', today())->count(),
            'pending' => (clone $provider->orders())->where('status', Order::STATUS_PENDING)->count(),
            'in_preparation' => (clone $provider->orders())->where('status', Order::STATUS_IN_PREPARATION)->count(),
        ];

        $orders = (clone $base)
            ->when($tab === 'today', fn ($query) => $query->whereDate('created_at', today()))
            ->when($tab === 'history', fn ($query) => $query->whereDate('created_at', '<', today()))
            ->paginate((int) ($data['per_page'] ?? 20))
            ->withQueryString();

        $mappedOrders = collect($orders->items())->map(function ($order) {
            $customerRating = $order->ratings->first(fn ($r) => (int) $r->reviewer_id === (int) $order->user_id);
            $providerRating = $order->ratings->first(fn ($r) => (int) $r->reviewer_id === (int) $order->provider->user_id);

            $arr = $order->toArray();
            // El PIN solo lo ve el comprador: el comercio pide el PIN en
            // mostrador pero nunca lo recibe por API (solo flag).
            $arr['has_delivery_pin'] = ! empty($order->delivery_pin);
            unset($arr['delivery_pin']);
            $arr['customer_rated'] = (bool) $customerRating;
            $arr['customer_rating'] = $customerRating ? [
                'stars' => $customerRating->stars,
                'comment' => $customerRating->comment,
            ] : null;
            $arr['provider_rated'] = (bool) $providerRating;
            $arr['provider_rating'] = $providerRating ? [
                'stars' => $providerRating->stars,
                'comment' => $providerRating->comment,
            ] : null;

            return $arr;
        });

        return response()->json([
            'success' => true,
            'provider' => [
                'id' => $provider->id,
                'business_name' => $provider->business_name,
                'is_active' => (bool) $provider->is_active,
                'trusted_drivers_enabled' => (bool) $provider->trusted_drivers_enabled,
            ],
            'statuses' => Order::STATUSES,
            'orders' => $mappedOrders,
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
            'counts' => $counts,
        ]);
    }

    /**
     * Pedidos del cliente logueado: alimenta la vista "Mis Pedidos".
     *
     * Solo los propios, nunca los de otro usuario aunque se pida otro filtro.
     */
    public function mine(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $status = $request->query('status');

        if (is_string($status) && $status !== '' && ! in_array($status, Order::STATUSES, true)) {
            return response()->json([
                'success' => false,
                'message' => 'El estado indicado no es válido.',
                'errors' => ['status' => ['El estado indicado no es válido.']],
            ], 422);
        }

        try {
            $orders = Auth::user()->orders()
                ->with([
                    'provider:id,business_name,is_active,user_id',
                    // provider.user.phone alimenta el botón "Ayuda / Contacto".
                    'provider.user:id,name,phone',
                    // Dirección del local para los pedidos con retiro.
                    'provider.user.primaryAddress',
                    // driver alimenta el circuito: el cliente ve quién lo lleva.
                    'driver:id,name,phone',
                    'items.options',
                    'address:id,street,number,floor_apartment,postal_code,notes,latitude,longitude',
                    'payments:id,order_id,provider,status,amount,created_at',
                    'ratings',
                    'disputes',
                ])
                ->when($status, fn ($query) => $query->withStatus($status))
                ->take(100)
                ->get()
                ->map(function ($order) {
                    $customerRating = $order->ratings->first(fn ($r) => (int) $r->reviewer_id === (int) $order->user_id);
                    $providerRating = $order->ratings->first(fn ($r) => (int) $r->reviewer_id === (int) $order->provider?->user_id);

                    $arr = $order->toArray();
                    $arr['pickup_address'] = $order->provider?->user?->primaryAddress?->formatted;
                    // El comprador ve su PIN (solo lectura) mientras el pedido sigue en curso;
                    // una vez cerrado o cancelado ya no se expone.
                    if ($order->status === Order::STATUS_DELIVERED
                        || $order->status === Order::STATUS_CANCELLED
                        || $order->delivery_status === 'delivered') {
                        unset($arr['delivery_pin']);
                    }
                    $arr['has_open_dispute'] = (bool) $order->disputes->first(fn ($d) => $d->status === \App\Models\OrderDispute::STATUS_OPEN);
                    $arr['customer_rated'] = (bool) $customerRating;
                    $arr['customer_rating'] = $customerRating ? [
                        'stars' => $customerRating->stars,
                        'comment' => $customerRating->comment,
                    ] : null;
                    $arr['provider_rated'] = (bool) $providerRating;
                    $arr['provider_rating'] = $providerRating ? [
                        'stars' => $providerRating->stars,
                        'comment' => $providerRating->comment,
                    ] : null;

                    return $arr;
                });
        } catch (\Exception $e) {
            Log::error('Error en mine orders: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al cargar los pedidos: '.$e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'statuses' => Order::STATUSES,
            'orders' => $orders,
        ]);
    }

    /**
     * Cambia el estado de un pedido dentro del flujo de seguimiento.
     *
     * Solo el dueno del comercio recorre la cadena (confirmado, en preparacion,
     * en camino, entregado) o cancela; el cliente unicamente puede cancelar su
     * propio pedido mientras este pueda cancelarse.
     */
    public function updateStatus(Request $request, Order $order)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', Order::STATUSES)],
            'delivery_type' => ['nullable', 'string', 'in:merchant,platform,takeaway'],
            'driver_id' => ['nullable', 'integer', 'exists:users,id'],
            // PIN que el cliente muestra al comercio para cerrar el pedido.
            'delivery_pin' => ['nullable', 'string'],
            // Tiempo estimado hasta la entrega (preparación + viaje del
            // repartidor). Solo el comercio lo fija al confirmar o lo ajusta.
            'estimated_minutes' => ['nullable', 'integer', 'min:5', 'max:300'],
        ]);

        $userId = (int) Auth::id();
        $isProvider = $order->provider !== null && (int) $order->provider->user_id === $userId;
        $isClient = (int) $order->user_id === $userId;

        if (! $isProvider && ! $isClient) {
            return response()->json([
                'success' => false,
                'message' => 'No tenes acceso a este pedido.',
            ], 403);
        }

        $allowed = $order->allowedTransitions(! $isProvider);

        if (! in_array($data['status'], $allowed, true)) {
            // Ajuste solo del tiempo estimado (mismo estado + minutos):
            // se permite sin transicionar.
            $onlyEta = $data['status'] === $order->status
                && array_key_exists('estimated_minutes', $data)
                && $data['estimated_minutes'] !== null;

            if (! $onlyEta) {
                return response()->json([
                    'success' => false,
                    'message' => 'El pedido no puede pasar de "'.$order->status.'" a "'.$data['status'].'".',
                    'errors' => ['status' => ['El estado indicado no es valido para este pedido.']],
                ], 422);
            }
        }

        // Cierre con PIN: el comercio registra el PIN que le muestra el
        // cliente (en mostrador o al retirar) para garantizar la entrega.
        if ($isProvider && $data['status'] === Order::STATUS_DELIVERED) {
            $pinError = app(\App\Services\DeliveryPinValidator::class)
                ->validate($order, $data['delivery_pin'] ?? null);

            if ($pinError !== null) {
                return response()->json($pinError, 422);
            }
        }

        $wasPending = $order->status === Order::STATUS_PENDING;

        // Puerta de pago: un pedido con Mercado Pago solo avanza con
        // cobro verificado (webhook o conciliación). Cancelar y los
        // ajustes de ETA siguen libres.
        if ($data['status'] !== Order::STATUS_CANCELLED
            && $data['status'] !== $order->status
            && $order->requiresVerifiedPayment()
            && ! $order->hasVerifiedCharge()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'El pago aún no está acreditado. Verificá el pago antes de continuar.',
                'errors' => ['status' => ['El pago aún no está acreditado.']],
            ], 422);
        }

        DB::transaction(function () use ($order, $data) {
            if ($data['status'] === Order::STATUS_CANCELLED) {
                $this->inventory->restoreCancelledOrder($order);
            }

            $updateData = ['status' => $data['status']];
            if ($data['status'] === Order::STATUS_DELIVERED) {
                $updateData['delivery_status'] = 'delivered';
                $updateData['delivery_pin_attempts'] = 0;
            }
            if (isset($data['delivery_type'])) {
                $updateData['delivery_type'] = $data['delivery_type'];
            }
            if (array_key_exists('driver_id', $data)) {
                $updateData['driver_id'] = $data['driver_id'];
                if ($data['driver_id']) {
                    $updateData['delivery_status'] = 'assigned';
                }
            }

            // Hora prometida visible para comercio, repartidor y cliente.
            // Al confirmar sin minutos explícitos se asumen 45 por defecto
            // para que el seguimiento siempre tenga una referencia.
            if (array_key_exists('estimated_minutes', $data) && $data['estimated_minutes'] !== null) {
                $updateData['estimated_minutes'] = (int) $data['estimated_minutes'];
                $updateData['estimated_delivery_at'] = now()->addMinutes((int) $data['estimated_minutes']);
            } elseif ($data['status'] === Order::STATUS_CONFIRMED && $order->estimated_delivery_at === null) {
                $updateData['estimated_minutes'] = 45;
                $updateData['estimated_delivery_at'] = now()->addMinutes(45);
            }

            $order->update($updateData);
        });

        // Cancelación temprana (cliente cancela en pending, antes de que el
        // comercio confirme): reembolso total automático si se pagó por MP.
        // Aditivo y seguro: si MP falla solo se registra, la cancelación ya quedó.
        if ($data['status'] === Order::STATUS_CANCELLED && $wasPending && $isClient) {
            try {
                app(\App\Services\OrderDisputeService::class)->refundOnEarlyCancel($order->fresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Reembolso auto cancelación falló: '.$e->getMessage(), ['order_id' => $order->id]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Estado actualizado.',
            'status' => $order->status,
            'order' => $order->load([
                'provider:id,business_name,is_active',
                'user:id,name,email',
                'items.options',
                'address:id,street,number,floor_apartment,postal_code,notes',
                'payments:id,order_id,provider,status,amount,created_at',
                'driver:id,name,phone',
            ]),
        ]);
    }

    /**
     * Ubicacion del repartidor para el seguimiento en vivo del cliente.
     *
     * Solo el dueno del pedido, el comercio o el repartidor asignado pueden
     * consultarla. Como aun no hay GPS real del repartidor, la posicion se
     * simula interpolando entre el comercio y el domicilio segun el tiempo
     * transcurrido desde que el pedido salio a reparto (ventana de 20 min).
     */
    public function driverLocation(Request $request, Order $order)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $userId = (int) Auth::id();
        $isClient = (int) $order->user_id === $userId;
        $isProvider = $order->provider !== null && (int) $order->provider->user_id === $userId;
        $isDriver = $order->driver_id !== null && (int) $order->driver_id === $userId;

        if (! ($isClient || $isProvider || $isDriver)) {
            return response()->json([
                'success' => false,
                'message' => 'No tenes acceso a este pedido.',
            ], 403);
        }

        $order->loadMissing([
            'driver:id,name,phone',
            'address:id,street,number,floor_apartment,postal_code,latitude,longitude',
            'provider.user.primaryAddress',
        ]);

        $addr = $order->address;
        $shopAddr = $order->provider?->user?->primaryAddress;

        $origin = ($shopAddr && $shopAddr->latitude !== null && $shopAddr->longitude !== null)
            ? ['latitude' => (float) $shopAddr->latitude, 'longitude' => (float) $shopAddr->longitude, 'label' => $order->provider->business_name ?? 'Comercio']
            : null;

        $destination = ($addr && $addr->latitude !== null && $addr->longitude !== null)
            ? [
                'latitude' => (float) $addr->latitude,
                'longitude' => (float) $addr->longitude,
                'label' => trim(($addr->street ?? '').' '.($addr->number ?? '')),
            ]
            : null;

        $driver = $order->driver
            ? ['id' => (int) $order->driver->id, 'name' => $order->driver->name, 'phone' => $order->driver->phone]
            : null;

        $trackable = $order->status === Order::STATUS_ON_THE_WAY
            && $order->delivery_type !== Order::DELIVERY_TYPE_TAKEAWAY
            && $driver !== null;

        $mapAvailable = $trackable && $origin !== null && $destination !== null;

        $driverLocation = null;
        $etaMinutos = null;
        $progress = 0.0;

        if ($trackable) {
            // Ventana estimada de reparto: 20 minutos desde la ultima
            // actualizacion del pedido (cuando salio a reparto).
            $windowMin = 20;
            $elapsedMin = 0.0;
            if ($order->updated_at) {
                $elapsedMin = min($windowMin, max(0.0, now()->diffInSeconds($order->updated_at, true) / 60));
            }
            $progress = min(0.95, $elapsedMin / $windowMin);
            $etaMinutos = (int) max(1, round($windowMin - $elapsedMin));

            if ($origin !== null && $destination !== null) {
                $driverLocation = [
                    'latitude' => round($origin['latitude'] + ($destination['latitude'] - $origin['latitude']) * $progress, 6),
                    'longitude' => round($origin['longitude'] + ($destination['longitude'] - $origin['longitude']) * $progress, 6),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'order_id' => (int) $order->id,
            'status' => $order->status,
            'delivery_type' => $order->delivery_type,
            'driver' => $driver,
            'origin' => $origin,
            'destination' => $destination,
            'driver_location' => $driverLocation,
            'progress' => round($progress, 4),
            'eta_minutos' => $etaMinutos,
            'simulated' => true,
            'map_available' => $mapAvailable,
            'updated_at' => $order->updated_at,
        ]);
    }

    /**
     * Registra el carrito como un pedido.
     *
     * Los precios NUNCA se toman del cliente: se resuelven desde products,
     * product_variants y product_options dentro de la misma transaccion.
     */
    public function store(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
            'delivery_type' => ['nullable', 'string', 'in:'.Order::DELIVERY_TYPE_DELIVERY.','.Order::DELIVERY_TYPE_TAKEAWAY],
            'address_id' => ['nullable', 'integer', 'exists:addresses,id'],
            'delivery_address_text' => ['nullable', 'string', 'max:500'],
            // El Mercado solo cobra por Mercado Pago (recaudacion en PideAca).
            'payment_method' => ['required', 'string', 'in:mercadopago,mercado_pago'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('fastdelivery.max_items_per_order')],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.config('fastdelivery.max_quantity_per_item')],
            'items.*.options' => ['nullable', 'array'],
            'items.*.options.*' => ['integer'],
        ]);

        $deliveryType = $data['delivery_type'] ?? Order::DELIVERY_TYPE_DELIVERY;
        $data['payment_method'] = 'mercadopago';

        $provider = Provider::where('id', $data['provider_id'])->where('is_active', true)->first();

        if (! $provider) {
            throw ValidationException::withMessages([
                'provider_id' => 'El comercio no esta disponible.',
            ]);
        }

        // El retiro en el local no lleva direccion: el pedido se prepara en el
        // comercio y queda fuera de la cola de repartidores.
        $address = null;
        // Direccion alternativa en texto libre ("Enviar a una direccion
        // diferente"): si viene con contenido reemplaza a address_id.
        $addressText = isset($data['delivery_address_text'])
            ? trim((string) $data['delivery_address_text'])
            : '';

        if ($deliveryType === Order::DELIVERY_TYPE_DELIVERY) {
            if ($addressText === '' && empty($data['address_id'])) {
                throw ValidationException::withMessages([
                    'address_id' => 'Selecciona la direccion de entrega.',
                ]);
            }

            if ($addressText === '') {
                $address = Address::where('id', $data['address_id'])
                    ->where('user_id', $user->id)
                    ->first();

                if (! $address) {
                    throw ValidationException::withMessages([
                        'address_id' => 'La direccion de entrega no pertenece a tu usuario.',
                    ]);
                }
            }
        }

        $order = DB::transaction(function () use ($data, $deliveryType, $provider, $user, $address, $addressText) {
            $order = Order::create([
                'provider_id' => $provider->id,
                'user_id' => $user->id,
                'address_id' => $address?->id,
                'delivery_address_text' => $addressText !== '' ? $addressText : null,
                'order_number' => Order::nextNumber(),
                'status' => Order::STATUS_PENDING,
                'delivery_type' => $deliveryType,
                'delivery_status' => $deliveryType === Order::DELIVERY_TYPE_TAKEAWAY
                    ? Order::DELIVERY_STATUS_NOT_REQUIRED
                    : 'pending',
                'payment_method' => $data['payment_method'],
                'notes' => $data['notes'] ?? null,
            ]);

            $subtotal = 0.0;
            $stockLines = [];

            foreach ($data['items'] as $index => $line) {
                $resolved = $this->resolveLine($provider, $line, $index);
                $unitPrice = $resolved['unit_price'];
                $quantity = (int) $line['quantity'];

                $stockLines[] = [
                    'product' => $resolved['product'],
                    'quantity' => $quantity,
                    'key' => "items.$index.quantity",
                ];

                $optionsTotal = $resolved['options']->sum(fn (ProductOption $option) => (float) $option->extra_price);
                $lineTotal = ($unitPrice + $optionsTotal) * $quantity;

                $item = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $resolved['product']->id,
                    'variant_id' => $resolved['variant']?->id,
                    'product_name' => $resolved['product']->name,
                    'variant_name' => $resolved['variant']?->name,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => $lineTotal,
                ]);

                foreach ($resolved['options'] as $option) {
                    OrderItemOption::create([
                        'order_item_id' => $item->id,
                        'group_name' => $option->optionGroup->name,
                        'option_name' => $option->name,
                        'extra_price' => $option->extra_price,
                    ]);
                }

                $subtotal += $lineTotal;
            }

            $this->inventory->applySale($provider, $order, $stockLines);

            $quote = $this->deliveryFee->quote($provider, $address, $deliveryType);

            $order->update([
                'subtotal' => $subtotal,
                'delivery_fee' => $quote['fee'],
                'delivery_distance_km' => $quote['distance_km'],
                // El descuento aplica sobre lo que el backend calcula (cupones en un paso posterior).
                'discount' => 0,
                'total' => $subtotal + $quote['fee'],
            ]);

            return $order;
        });

        return response()->json([
            'success' => true,
            'message' => 'Pedido registrado correctamente.',
            'order' => $order->load('items.options'),
        ], 201);
    }

    /**
     * Cotiza el envio para una direccion antes de confirmar el carrito.
     * Devuelve el monto exacto, los km usados y el precio de referencia.
     */
    public function quote(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
            'address_id' => ['nullable', 'integer', 'exists:addresses,id'],
            'delivery_type' => ['nullable', 'string', 'in:'.Order::DELIVERY_TYPE_DELIVERY.','.Order::DELIVERY_TYPE_TAKEAWAY],
        ]);

        $provider = Provider::where('id', $data['provider_id'])->where('is_active', true)->first();

        if (! $provider) {
            return response()->json([
                'success' => false,
                'message' => 'El comercio no esta disponible.',
            ], 404);
        }

        $deliveryType = $data['delivery_type'] ?? Order::DELIVERY_TYPE_DELIVERY;
        $address = null;

        if ($deliveryType === Order::DELIVERY_TYPE_DELIVERY && ! empty($data['address_id'])) {
            $address = Address::where('id', $data['address_id'])
                ->where('user_id', Auth::id())
                ->first();
        }

        $quote = $this->deliveryFee->quote($provider, $address, $deliveryType);

        return response()->json([
            'success' => true,
            'delivery_fee' => $quote['fee'],
            'distance_km' => $quote['distance_km'],
            'mode' => $quote['mode'],
            'source' => $quote['source'],
            'estimate' => $this->deliveryFee->estimateFor($provider),
        ]);
    }

    /**
     * Estado del pago de un pedido (para el flujo "pagar antes de
     * confirmar"). Solo el dueno, el comercio o un Admin. Si el cobro de MP
     * sigue pendiente lo consulta en MP para acreditarlo al instante.
     */
    public function paymentStatus(Request $request, Order $order)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();
        $isOwner = (int) $order->user_id === (int) $user->id;
        $isMerchant = $order->provider !== null && (int) $order->provider->user_id === (int) $user->id;

        if (! $isOwner && ! $isMerchant && ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés acceso a este pedido.',
            ], 403);
        }

        $charge = Charge::where('order_type', 'order')
            ->where('order_id', $order->id)
            ->latest('id')
            ->first();

        if ($charge && $charge->status === Charge::STATUS_PENDING) {
            $status = app(\App\Services\CheckoutService::class)->syncPendingCharge(
                $charge,
                $request->boolean('force') ? 0 : 3
            );
            if ($status !== $charge->status) {
                $charge = $charge->fresh() ?: $charge;
            }
        }

        return response()->json([
            'success' => true,
            'charge' => $charge ? [
                'id' => $charge->id,
                'status' => $charge->status,
                'method' => $charge->method,
                'amount' => (float) $charge->amount,
                'paid' => $charge->status === Charge::STATUS_VERIFIED,
            ] : null,
        ]);
    }

    /**
     * Califica un pedido entregado. Tanto el cliente como el comercio (prestador)
     * pueden calificarse mutuamente. Una sola calificacion por autor y pedido.
     */
    public function rateOrder(Request $request, Order $order)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $userId = Auth::id();
        $order->loadMissing(['provider', 'ratings']);

        $isCustomer = (int) $order->user_id === (int) $userId;
        $isMerchant = (int) $order->provider->user_id === (int) $userId;

        if (! $isCustomer && ! $isMerchant) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés permisos para calificar este pedido.',
            ], 403);
        }

        if ($order->status !== Order::STATUS_DELIVERED) {
            return response()->json([
                'success' => false,
                'message' => 'Solo se pueden calificar pedidos entregados.',
            ], 422);
        }

        $data = $request->validate([
            'stars' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $rateeId = $isCustomer ? $order->provider->user_id : $order->user_id;

        $existing = $order->ratings->first(fn ($r) => (int) $r->reviewer_id === (int) $userId);
        if ($existing) {
            return response()->json([
                'success' => false,
                'message' => 'Ya calificaste este pedido.',
            ], 422);
        }

        try {
            $rating = DB::transaction(function () use ($order, $userId, $rateeId, $data) {
                $rating = OrderRating::create([
                    'order_id' => $order->id,
                    'reviewer_id' => $userId,
                    'ratee_id' => $rateeId,
                    'stars' => $data['stars'],
                    'comment' => $data['comment'] ?? null,
                ]);

                // Actualizar rating consolidado y conteo del provider
                $providerUserId = $order->provider->user_id;
                $allRatings = OrderRating::where('ratee_id', $providerUserId);
                $count = $allRatings->count();

                // Sin calificaciones contra el comercio, el promedio es null:
                // guardarlo como 0.00 lo sacaria de la portada (rating >= 4.0).
                $order->provider->rating = $count > 0
                    ? round((float) $allRatings->avg('stars'), 2)
                    : null;
                $order->provider->rating_count = (int) $count;
                $order->provider->save();

                return $rating;
            });
        } catch (\Exception $e) {
            Log::error('Calificacion pedido: no se pudo registrar en la orden #'.$order->id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo registrar la calificacion. Intenta nuevamente.',
            ], 500);
        }

        $order->load('ratings');
        $customerRating = $order->ratings->first(fn ($r) => (int) $r->reviewer_id === (int) $order->user_id);
        $providerRating = $order->ratings->first(fn ($r) => (int) $r->reviewer_id === (int) $order->provider->user_id);

        return response()->json([
            'success' => true,
            'message' => $isCustomer ? 'Gracias por calificar al comercio.' : 'Gracias por calificar al cliente.',
            'rating' => [
                'id' => $rating->id,
                'order_id' => $rating->order_id,
                'reviewer_id' => $rating->reviewer_id,
                'ratee_id' => $rating->ratee_id,
                'stars' => $rating->stars,
                'comment' => $rating->comment,
                'created_at' => $rating->created_at?->toIso8601String(),
            ],
            'customer_rated' => (bool) $customerRating,
            'customer_rating' => $customerRating ? [
                'stars' => $customerRating->stars,
                'comment' => $customerRating->comment,
            ] : null,
            'provider_rated' => (bool) $providerRating,
            'provider_rating' => $providerRating ? [
                'stars' => $providerRating->stars,
                'comment' => $providerRating->comment,
            ] : null,
            'provider_global_rating' => $order->provider->fresh()->rating,
        ]);
    }

    /**
     * Resuelve una linea del carrito contra la base: producto, variante, precio
     * unitario y opciones validas. Ningun valor proviene del cliente.
     *
     * @return array{product: Product, variant: ProductVariant|null, unit_price: float, options: Collection}
     */
    private function resolveLine(Provider $provider, array $line, int $index): array
    {
        $key = "items.$index.product_id";
        $variantKey = "items.$index.variant_id";

        $product = Product::where('id', $line['product_id'])
            ->where('provider_id', $provider->id)
            ->where('is_available', true)
            ->first();

        if (! $product) {
            throw ValidationException::withMessages([
                $key => 'El producto no existe o no esta disponible en este comercio.',
            ]);
        }

        $variant = null;

        if (! empty($line['variant_id'])) {
            $variant = ProductVariant::where('id', $line['variant_id'])
                ->where('product_id', $product->id)
                ->where('is_available', true)
                ->first();

            if (! $variant) {
                throw ValidationException::withMessages([
                    $variantKey => 'La variante seleccionada no esta disponible.',
                ]);
            }
        }

        return [
            'product' => $product,
            'variant' => $variant,
            'unit_price' => $variant ? (float) $variant->price : (float) $product->price,
            'options' => $this->resolveOptions($product, $line, $index),
        ];
    }

    /**
     * Valida que las opciones pertenezcan al producto y devuelve el modelo real.
     *
     * @return Collection<int, ProductOption>
     */
    private function resolveOptions(Product $product, array $line, int $index)
    {
        $optionIds = $line['options'] ?? [];

        if (empty($optionIds)) {
            return collect();
        }

        $options = ProductOption::with('optionGroup')
            ->whereIn('id', $optionIds)
            ->where('is_available', true)
            ->whereHas('optionGroup', function ($query) use ($product) {
                $query->where('product_id', $product->id);
            })
            ->get();

        if ($options->count() !== count(array_unique($optionIds))) {
            throw ValidationException::withMessages([
                "items.$index.options" => 'Una de las opciones no pertenece al producto o no esta disponible.',
            ]);
        }

        foreach ($options->groupBy('option_group_id') as $group) {
            $definition = $group->first()->optionGroup;
            $count = $group->count();

            if ($count < $definition->min_choices || $count > $definition->max_choices) {
                throw ValidationException::withMessages([
                    "items.$index.options" => 'La cantidad de opciones de "'.$definition->name.'" no es válida.',
                ]);
            }
        }

        return $options->values();
    }
}
