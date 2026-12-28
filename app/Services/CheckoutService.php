<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\MpSellerAccount;
use App\Models\Order;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\SettlementItem;
use App\Models\User;
use App\Support\FeeCalculator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Checkout Mercado Pago (cuenta única recaudadora de PideAca).
 *
 * Flujo: se crea/actualiza el charge del pedido con medio 'mercadopago',
 * se genera la preferencia de Checkout Pro y el webhook confirma el pago.
 * Todo es idempotente por charge y por payment id de MP.
 *
 * Todo el dinero entra a la cuenta de PideAca (sin split, ni aunque el
 * comercio tenga cuenta MP conectada); la liquidación al comercio se
 * gestiona manualmente desde Finanzas.
 */
class CheckoutService
{
    public function __construct(
        protected BillingService $billing,
        protected MercadoPagoGateway $gateway
    ) {}

    /**
     * Inicia el pago MP de un pedido. Devuelve init_point + charge.
     *
     * @param  array{app?: string|null, screen?: string|null, ref?: string|null, return_path?: string|null}  $origin
     *         Desde que aplicacion y ventana se lanzo el cobro (ver PaymentOrigin).
     */
    public function startMercadoPago(string $orderType, int $orderId, string $returnBaseUrl, string $notificationUrl, array $origin = []): array
    {
        if (! $this->gateway->configured()) {
            throw ValidationException::withMessages([
                'mercadopago' => 'El pago con Mercado Pago no está disponible por el momento.',
            ]);
        }

        $module = $orderType === 'service_order' ? 'hogar' : 'mercado';

        $ownerId = $orderType === 'service_order'
            ? optional(ServiceOrder::find($orderId))->user_id
            : optional(Order::find($orderId))->user_id;

        if (! $ownerId) {
            throw ValidationException::withMessages([
                'order' => 'El pedido no existe.',
            ]);
        }

        $total = $orderType === 'service_order'
            ? (float) (optional(ServiceOrder::find($orderId))->total ?? 0)
            : (float) (optional(Order::find($orderId))->total ?? 0);

        if ($total <= 0) {
            throw ValidationException::withMessages([
                'order' => 'El pedido no tiene monto a cobrar.',
            ]);
        }

        return DB::transaction(function () use ($module, $orderType, $orderId, $total, $returnBaseUrl, $notificationUrl, $origin) {
            $charge = Charge::where('order_type', $orderType)->where('order_id', $orderId)->first();

            if ($charge && $charge->status === Charge::STATUS_VERIFIED) {
                throw ValidationException::withMessages([
                    'order' => 'Ese pedido ya está pagado.',
                ]);
            }

            if (! $charge) {
                $charge = $this->billing->registerManualCharge(
                    $module,
                    $orderType,
                    $orderId,
                    $total,
                    Charge::METHOD_MERCADOPAGO,
                    null,
                    'ARS'
                );
            }

            // El cobro siempre se recauda en la cuenta de PideAca: sin split
            // ni application_fee aunque el comercio conectó su cuenta MP.
            // El pago al comercio se liquida manual desde Finanzas.
            $sellerToken = null;
            $split = false;
            $splitFee = null;

            $originQuery = $this->originQuery($origin);

            $pref = $this->gateway->createPreference([
                'title' => 'Pedido #'.$orderId.' - PideAca',
                'amount' => (float) $charge->amount,
                'currency' => $charge->currency,
                'external_reference' => 'charge:'.$charge->id,
                'back_urls' => [
                    'success' => rtrim($returnBaseUrl, '/').'?status=success&charge_id='.$charge->id.$originQuery,
                    'failure' => rtrim($returnBaseUrl, '/').'?status=failure&charge_id='.$charge->id.$originQuery,
                    'pending' => rtrim($returnBaseUrl, '/').'?status=pending&charge_id='.$charge->id.$originQuery,
                ],
                'notification_url' => $notificationUrl,
            ], $sellerToken, $splitFee);

            $charge->update([
                'transaction_reference' => $pref['id'],
                'split_marketplace' => $split,
            ] + $this->originAttributes($origin));

            return [
                'charge' => $charge->fresh(),
                'init_point' => $pref['init_point'],
                'preference_id' => $pref['id'],
                'split' => $split,
            ];
        });
    }

    /**
     * Inicia el pago MP de la seña de un trabajo (10% del total aprobado).
     *
     * El dinero entra a la cuenta de PideAca (sin split): queda retenido en
     * garantia hasta que el trabajo se finalize, momento en el que PideAca
     * descuenta su comision y liquida el resto al prestador.
     *
     * @param  array{app?: string|null, screen?: string|null, ref?: string|null, return_path?: string|null}  $origin
     *         Desde que aplicacion y ventana se lanzo el cobro (ver PaymentOrigin).
     * @return array{charge: Charge, init_point: string, preference_id: string, amount: float}
     */
    public function startDepositCheckout(
        ServiceOrder $order,
        string $returnBaseUrl,
        string $notificationUrl,
        array $origin = []
    ): array {
        if (! $this->gateway->configured()) {
            throw ValidationException::withMessages([
                'mercadopago' => 'El pago con Mercado Pago no está disponible por el momento.',
            ]);
        }

        $amount = $this->depositAmountFor($order);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'order' => 'Esta orden no tiene monto para la seña.',
            ]);
        }

        return DB::transaction(function () use ($order, $amount, $returnBaseUrl, $notificationUrl, $origin) {
            $charge = Charge::where('order_type', 'service_order')
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->first();

            if ($charge && $charge->status === Charge::STATUS_VERIFIED) {
                throw ValidationException::withMessages([
                    'order' => 'La seña de este trabajo ya está pagada.',
                ]);
            }

            $quote = FeeCalculator::quote('hogar', $amount, 'AR', 'ARS');

            if ($charge) {
                // Reutiliza el cobro de la orden y lo deja por el monto de la seña.
                $charge->update([
                    'amount' => $amount,
                    'method' => Charge::METHOD_MERCADOPAGO,
                    'fee_rule_id' => $quote['rule_id'],
                    'fee_percent' => $quote['percent'],
                    'fee_fixed' => $quote['fixed_fee'],
                    'fee_min' => $quote['min_fee'],
                    'fee' => $quote['fee'],
                    'net' => $quote['net'],
                    'split_marketplace' => false,
                ]);
            } else {
                $charge = $this->billing->registerManualCharge(
                    'hogar',
                    'service_order',
                    (int) $order->id,
                    $amount,
                    Charge::METHOD_MERCADOPAGO,
                    null,
                    'ARS'
                );
            }

            $originQuery = $this->originQuery($origin);

            $pref = $this->gateway->createPreference([
                'title' => 'Seña - Servicio #'.$order->id.' - PideAca',
                'amount' => $amount,
                'currency' => 'ARS',
                'external_reference' => 'charge:'.$charge->id,
                'back_urls' => [
                    'success' => rtrim($returnBaseUrl, '/').'?status=success&charge_id='.$charge->id.$originQuery,
                    'failure' => rtrim($returnBaseUrl, '/').'?status=failure&charge_id='.$charge->id.$originQuery,
                    'pending' => rtrim($returnBaseUrl, '/').'?status=pending&charge_id='.$charge->id.$originQuery,
                ],
                'notification_url' => $notificationUrl,
            ]);

            $charge->update([
                'transaction_reference' => $pref['id'],
                'split_marketplace' => false,
            ] + $this->originAttributes($origin));

            return [
                'charge' => $charge->fresh(),
                'init_point' => $pref['init_point'],
                'preference_id' => $pref['id'],
                'amount' => $amount,
            ];
        });
    }

    /**
     * Monto de la seña de un trabajo (10% del total aprobado).
     */
    public function depositAmountFor(ServiceOrder $order): float
    {
        $total = (float) $order->total_amount;

        if ($total <= 0) {
            $total = (float) $order->visit_fee + (float) $order->additional_cost;
        }

        if ($total <= 0) {
            return 0.0;
        }

        $percent = \App\Support\DepositSettings::percent();

        return round($total * $percent / 100, 2);
    }

    /**
     * Seña verificada: el presupuesto aprobado habilita el trabajo y la seña
     * queda asentada como retenida en garantia.
     */
    private function resumeServiceOrderAfterDeposit(Charge $charge): void
    {
        if ($charge->order_type !== 'service_order') {
            return;
        }

        $order = ServiceOrder::whereKey($charge->order_id)->first();

        if (! $order) {
            return;
        }

        $isProposalQuote = $order->order_type === ServiceOrder::TYPE_QUOTE
            && $order->status === ServiceOrder::STATUS_ACCEPTED;

        if (! $isProposalQuote && $order->status !== ServiceOrder::STATUS_QUOTED) {
            return;
        }

        if ($isProposalQuote) {
            // Presupuesto por propuesta: el cliente ya acepto y pago la sena;
            // el estado se mantiene ACCEPTED hasta que el prestador salga a
            // hacer el trabajo.
            $order->escrow_status = ServiceOrder::ESCROW_HOLDING;
            $order->deposit_amount = $this->depositAmountFor($order);
            $order->save();

            Log::info('Seña pagada: presupuesto de la orden #'.$order->id
                .' confirmado (seña $'.number_format((float) $order->deposit_amount, 2, ',', '.').').');

            return;
        }

        $order->status = ServiceOrder::STATUS_IN_PROGRESS;
        $order->escrow_status = ServiceOrder::ESCROW_HOLDING;
        $order->deposit_amount = $this->depositAmountFor($order);
        $order->total_amount = round((float) $order->visit_fee + (float) $order->additional_cost, 2);
        $order->save();

        Log::info('Seña pagada: la orden #'.$order->id.' queda en proceso (seña $'
            .number_format((float) $order->deposit_amount, 2, ',', '.').').');
    }

    /**
     * Atributos del origen del pago que se guardan en el cobro.
     *
     * @param  array{app?: string|null, screen?: string|null, ref?: string|null, return_path?: string|null}  $origin
     * @return array<string, string|null>
     */
    private function originAttributes(array $origin): array
    {
        return [
            'origin_app' => $origin['app'] ?? null,
            'origin_screen' => $origin['screen'] ?? null,
            'origin_ref' => $origin['ref'] ?? null,
            'return_path' => $origin['return_path'] ?? null,
        ];
    }

    /**
     * Datos del origen que viajan en la URL de retorno de Mercado Pago, para
     * que la pagina de vuelta sepa de donde vino el pago sin depender de la
     * base (y sin exponer el destino crudo).
     *
     * @param  array{app?: string|null, screen?: string|null, ref?: string|null, return_path?: string|null}  $origin
     */
    private function originQuery(array $origin): string
    {
        $params = array_filter([
            'app' => $origin['app'] ?? null,
            'screen' => $origin['screen'] ?? null,
            'ref' => $origin['ref'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        return $params ? '&'.http_build_query($params) : '';
    }

    /**
     * Vendedor del pedido (dueño del comercio/prestador que cobra).
     */
    public function sellerUserId(string $orderType, int $orderId): ?int
    {
        if ($orderType === 'service_order') {
            $merchantUserId = ServiceOrder::whereKey($orderId)->value('merchant_id');
            $merchant = $merchantUserId ? Provider::find($merchantUserId) : null;

            return $merchant?->user_id;
        }

        $providerId = Order::whereKey($orderId)->value('provider_id');

        return $providerId ? Provider::whereKey($providerId)->value('user_id') : null;
    }

    /**
     * Token MP vigente del vendedor (renueva si venció). Null si el
     * vendedor no conectó su cuenta: ahí se recauda en PideAca.
     */
    public function sellerToken(int $userId): ?string
    {
        $account = MpSellerAccount::where('user_id', $userId)->first();

        if (! $account) {
            return null;
        }

        if (! $account->isExpired()) {
            return $account->access_token;
        }

        if (! $account->refresh_token) {
            return null;
        }

        $fresh = $this->gateway->refreshAccessToken($account->refresh_token);

        if (! is_array($fresh) || empty($fresh['access_token'])) {
            return null;
        }

        $account->update([
            'access_token' => (string) $fresh['access_token'],
            'refresh_token' => isset($fresh['refresh_token']) ? (string) $fresh['refresh_token'] : $account->refresh_token,
            'expires_at' => isset($fresh['expires_in']) ? now()->addSeconds((int) $fresh['expires_in']) : null,
        ]);

        return $account->fresh()->access_token;
    }

    /**
     * Procesa un webhook de MP. Devuelve el estado resultante ('verified', 'pending', 'ignored').
     */
    public function handleWebhook(array $payload, ?string $xSignature, ?string $xRequestId): string
    {
        $type = $payload['type'] ?? null;
        $dataId = (string) ($payload['data']['id'] ?? '');

        if ($type !== 'payment' || $dataId === '') {
            return 'ignored';
        }

        if (! MercadoPagoGateway::validSignature($xSignature, $xRequestId, $dataId)) {
            Log::warning('MP webhook con firma inválida', ['data_id' => $dataId]);

            throw ValidationException::withMessages(['webhook' => 'Firma inválida.']);
        }

        return DB::transaction(function () use ($dataId) {
            $existing = Charge::where('transaction_reference', $dataId)
                ->where('status', Charge::STATUS_VERIFIED)
                ->first();

            if ($existing) {
                return 'verified';
            }

            $payment = $this->gateway->getPayment($dataId);

            if (! $payment) {
                return 'ignored';
            }

            $external = (string) ($payment['external_reference'] ?? '');

            if (! str_starts_with($external, 'charge:')) {
                return 'ignored';
            }

            $charge = Charge::whereKey((int) substr($external, strlen('charge:')))->lockForUpdate()->first();

            if (! $charge) {
                return 'ignored';
            }

            return $this->applyVerifiedPaymentLocked($charge, $dataId, $payment);
        });
    }

    /**
     * Acredita un cobro consultando MP directamente, sin depender del webhook.
     * Usado en la vuelta del pago, en el polling de estado y en reconciliación.
     * Idempotente: si el cobro ya está verificado no hace consultas ni asientos.
     *
     * @return string 'verified' | 'pending' | 'ignored'
     */
    public function settleChargeFromMp(Charge $charge, ?string $paymentId = null): string
    {
        if ($charge->status === Charge::STATUS_VERIFIED) {
            return 'verified';
        }

        if ($charge->status !== Charge::STATUS_PENDING) {
            return 'ignored';
        }

        $payment = $this->fetchPaymentForCharge($charge, $paymentId);

        if (! $payment || empty($payment['id'])) {
            return 'pending';
        }

        $dataId = (string) $payment['id'];

        return DB::transaction(function () use ($charge, $dataId, $payment) {
            $locked = Charge::whereKey($charge->getKey())->lockForUpdate()->first();

            if (! $locked) {
                return 'ignored';
            }

            return $this->applyVerifiedPaymentLocked($locked, $dataId, $payment, false);
        });
    }

    /**
     * Verifica un cobro pendiente en MP con throttle por cobro, para usar en
     * endpoints de consulta frecuente sin saturar la API de Mercado Pago.
     *
     * @return string Estado actual del cobro en BD (Charge::STATUS_*).
     */
    public function syncPendingCharge(Charge $charge, int $throttleSeconds = 3, ?string $paymentId = null): string
    {
        if ($charge->status !== Charge::STATUS_PENDING || $charge->method !== Charge::METHOD_MERCADOPAGO) {
            return (string) $charge->status;
        }

        $key = 'mp_instant_verify:'.(int) $charge->getKey();
        $hasPaymentId = $paymentId !== null && trim($paymentId) !== '';

        // Si MP nos devuelve un payment_id concreto en la vuelta, se verifica
        // siempre en el acto aunque un poll reciente haya dejado throttle.
        if (! $hasPaymentId && $throttleSeconds > 0 && Cache::has($key)) {
            return (string) $charge->status;
        }

        if ($throttleSeconds > 0) {
            Cache::put($key, 1, now()->addSeconds($throttleSeconds));
        }

        try {
            $this->settleChargeFromMp($charge, $paymentId);

            return (string) ($charge->fresh()?->status ?? $charge->status);
        } catch (\Throwable $e) {
            Log::warning('No se pudo verificar el cobro en MP al instante', [
                'charge_id' => $charge->id,
                'error' => $e->getMessage(),
            ]);

            return (string) $charge->status;
        }
    }

    /**
     * Busca el pago del cobro en MP: por id (retorno/webhook) o por external_reference.
     * Si es un cobro con split y el pago viene de la cuenta del vendedor, confirma
     * con el token del vendedor (con fallback al de la app recaudadora).
     *
     * @return array<string, mixed>|null
     */
    private function fetchPaymentForCharge(Charge $charge, ?string $paymentId = null): ?array
    {
        $token = null;
        if ($charge->split_marketplace) {
            $sellerId = $this->sellerUserId($charge->order_type, $charge->order_id);
            $token = $sellerId ? $this->sellerToken($sellerId) : null;
        }

        $externalRef = 'charge:'.(int) $charge->getKey();

        if ($paymentId !== null) {
            $cleanId = trim($paymentId);

            if ($cleanId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $cleanId) === 1) {
                $payment = $this->gateway->getPayment($cleanId, $token);

                // Solo se acepta si el pago pertenece a ESTE cobro: evita
                // acreditar con un payment_id de otra compra pegado en la URL.
                if ($payment && (string) ($payment['external_reference'] ?? '') === $externalRef) {
                    return $payment;
                }
            }
        }

        $results = $this->gateway->searchPaymentsByExternalReference($externalRef, $token);

        if ($token !== null && ! $results) {
            $results = $this->gateway->searchPaymentsByExternalReference($externalRef);
        }

        $fallback = null;
        foreach ($results as $candidate) {
            if (! is_array($candidate) || (string) ($candidate['external_reference'] ?? '') !== $externalRef) {
                continue;
            }
            if (($candidate['status'] ?? null) === 'approved') {
                return $candidate;
            }
            $fallback ??= $candidate;
        }

        return $fallback;
    }

    /**
     * Aplica el resultado del pago sobre el cobro dentro de una transacción
     * con el registro ya bloqueado (misma regla para webhook y verificación directa).
     *
     * @param  array<string, mixed>  $payment
     */
    private function applyVerifiedPaymentLocked(Charge $charge, string $dataId, array $payment, bool $recordReferenceOnPending = true): string
    {
        if ($charge->status === Charge::STATUS_VERIFIED) {
            return 'verified';
        }

        // Pagos con split viven en la cuenta del vendedor: se confirma
        // el estado con su token (con fallback al de la app).
        if ($charge->split_marketplace && ($payment['status'] ?? null) !== 'approved') {
            $splitSellerId = $this->sellerUserId($charge->order_type, $charge->order_id);
            $splitToken = $splitSellerId ? $this->sellerToken($splitSellerId) : null;

            if ($splitToken) {
                $payment = $this->gateway->getPayment($dataId, $splitToken) ?? $payment;
            }
        }

        if (($payment['status'] ?? null) !== 'approved') {
            if ($recordReferenceOnPending) {
                $charge->update(['transaction_reference' => $dataId]);
            }

            return 'pending';
        }

        // Anti-replay: un mismo pago de MP no puede acreditar dos cobros.
        $alreadyCredited = Charge::where('transaction_reference', $dataId)
            ->where('status', Charge::STATUS_VERIFIED)
            ->where('id', '<>', $charge->getKey())
            ->exists();

        if ($alreadyCredited) {
            Log::warning('Pago de MP ya asociado a otro cobro verificado; no se acredita de nuevo', [
                'charge_id' => $charge->id,
                'payment_id' => $dataId,
            ]);

            return 'ignored';
        }

        $charge->update(['status' => Charge::STATUS_VERIFIED, 'transaction_reference' => $dataId]);

        // El asiento de comisión ya existe desde el registro del cobro.
        if ($charge->split_marketplace) {
            $this->settleSplitCharge($charge->fresh(), $dataId);
        }

        // Seña del trabajo pagada: el presupuesto aprobado habilita el
        // trabajo (el cliente ya no tiene que hacer nada más).
        $this->resumeServiceOrderAfterDeposit($charge->fresh());

        return 'verified';
    }

    /**
     * Liquidación automática de un cobro con split: como el dinero ya fue
     * directo al vendedor, se crea la liquidación y se marca pagada con la
     * referencia del pago de MP. Idempotente por item de liquidación.
     */
    private function settleSplitCharge(Charge $charge, string $paymentId): void
    {
        $sellerId = $this->sellerUserId($charge->order_type, $charge->order_id);

        if (! $sellerId) {
            return;
        }

        $already = SettlementItem::where('reference_type', 'charge')
            ->where('reference_id', $charge->id)
            ->exists();

        if ($already) {
            return;
        }

        $seller = User::find($sellerId);

        if (! $seller) {
            return;
        }

        $settlement = $this->billing->createSettlement(
            $seller,
            (string) ($charge->currency ?: 'ARS'),
            [$charge->id],
            null,
            'Automática MP split'
        );
        $this->billing->paySettlement($settlement, 'MP:'.$paymentId);
    }
}
