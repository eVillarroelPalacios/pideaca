<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    use HasFactory;

    /**
     * Integración no intrusiva con el motor de dinero (Fase 1).
     *
     * Al guardarse un pedido con medio en efectivo/transferencia se intenta
     * registrar su cobro. Nunca rompe el flujo del pedido: cualquier error
     * se reporta y se sigue. La idempotencia la garantiza el propio motor
     * (un cobro por pedido).
     */
    protected static function booted(): void
    {
        static::saved(function (Order $order) {
            \App\Support\CheckoutCharge::tryRegisterForOrder($order);
        });

        // PIN de entrega: se genera solo si viene vacío (lo ya existente,
        // incluidos los tests que fijan PIN, no se toca).
        static::creating(function (Order $order) {
            if (empty($order->delivery_pin)) {
                $order->delivery_pin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            }
        });
    }

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_IN_PREPARATION = 'in_preparation';

    public const STATUS_ON_THE_WAY = 'on_the_way';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_IN_PREPARATION,
        self::STATUS_ON_THE_WAY,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
    ];

    /** Modalidades de entrega elegidas por el cliente en el carrito. */
    public const DELIVERY_TYPE_DELIVERY = 'delivery';

    public const DELIVERY_TYPE_TAKEAWAY = 'takeaway';

    /** El pedido no requiere reparto: se retira en el local. */
    public const DELIVERY_STATUS_NOT_REQUIRED = 'not_required';

    /**
     * Flujo de seguimiento: de cada estado solo se aceptan los siguientes.
     * El comercio recorre la cadena completa; el cliente unicamente cancela.
     */
    public const TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_CONFIRMED, self::STATUS_CANCELLED],
        self::STATUS_CONFIRMED => [self::STATUS_IN_PREPARATION, self::STATUS_CANCELLED],
        self::STATUS_IN_PREPARATION => [self::STATUS_ON_THE_WAY, self::STATUS_CANCELLED],
        self::STATUS_ON_THE_WAY => [self::STATUS_DELIVERED],
        self::STATUS_DELIVERED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'provider_id',
        'user_id',
        'address_id',
        'delivery_address_text',
        'customer_subscription_id',
        'order_number',
        'status',
        'subtotal',
        'delivery_fee',
        'delivery_distance_km',
        'estimated_minutes',
        'estimated_delivery_at',
        'discount',
        'total',
        'payment_method',
        'notes',
        // Campos del módulo de reparto (Módulo C). Sin ellos en esta lista,
        // update() los descartaba en silencio y "Tomar pedido" no asignaba nada.
        'delivery_type',
        'driver_id',
        'delivery_status',
        'delivery_pin',
        'delivery_pin_attempts',
        // Se completa solo cuando el comercio decide enviar el pedido al
        // pool general de forma manual (sin fallback automatico).
        'released_to_pool_at',
    ];

    public function disputes(): HasMany
    {
        return $this->hasMany(OrderDispute::class);
    }

    public function openDispute(): ?OrderDispute
    {
        if ($this->relationLoaded('disputes')) {
            return $this->disputes->first(fn ($d) => $d->status === OrderDispute::STATUS_OPEN);
        }

        return $this->disputes()->where('status', OrderDispute::STATUS_OPEN)->first();
    }

    protected $casts = [
        'subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'delivery_distance_km' => 'decimal:2',
        'estimated_delivery_at' => 'datetime',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'released_to_pool_at' => 'datetime',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    /**
     * Suscripcion que genero el pedido; null en los pedidos del carrito.
     */
    public function customerSubscription(): BelongsTo
    {
        return $this->belongsTo(CustomerSubscription::class);
    }

    /**
     * Numero de pedido legible y unico, con la misma clave que usaba el controlador.
     */
    public static function nextNumber(): string
    {
        return config('fastdelivery.order_number_prefix').'-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(OrderRating::class, 'order_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function deliveryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function scopeWithStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * El comercio libero manualmente el pedido al pool general.
     */
    public function isReleasedToPool(): bool
    {
        return $this->released_to_pool_at !== null;
    }

    /**
     * El cliente retira el pedido en el local: queda fuera de la cola de
     * repartidores y no se le cobra envio.
     */
    public function isTakeaway(): bool
    {
        return $this->delivery_type === self::DELIVERY_TYPE_TAKEAWAY;
    }

    /**
     * Medios online: la ruta solo avanza con cobro verificado. Efectivo
     * (se cobra al entregar) y transferencia (conciliación manual)
     * mantienen su flujo actual.
     */
    public const PREPAID_METHODS = [Charge::METHOD_MERCADOPAGO, 'mercado_pago'];

    /**
     * ¿Este pedido exige pago verificado para avanzar? Solo Mercado Pago.
     */
    public function requiresVerifiedPayment(): bool
    {
        return in_array($this->payment_method, self::PREPAID_METHODS, true);
    }

    /**
     * ¿Tiene al menos un cobro verificado (webhook MP o conciliación)?
     */
    public function hasVerifiedCharge(): bool
    {
        return Charge::where('order_type', 'order')
            ->where('order_id', $this->id)
            ->where('status', Charge::STATUS_VERIFIED)
            ->exists();
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING,
            self::STATUS_CONFIRMED,
            self::STATUS_IN_PREPARATION,
        ], true);
    }

    /**
     * Estados a los que esta orden puede pasar desde su estado actual.
     *
     * @param  bool  $asClient  el cliente solo puede cancelar mientras el pedido
     *                          todavia no este en preparacion.
     * @return array<int, string>
     */
    public function allowedTransitions(bool $asClient = false): array
    {
        $transitions = self::TRANSITIONS[$this->status] ?? [];

        if (! $asClient) {
            return $transitions;
        }

        return array_values(array_filter(
            $transitions,
            fn (string $status) => $status === self::STATUS_CANCELLED && $this->isCancellable()
        ));
    }
}
