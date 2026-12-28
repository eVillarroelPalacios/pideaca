<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Mercado Pago sin SDK (HTTP directo + HMAC manual).
 *
 * Fase 3: Checkout Pro con cuenta única recaudadora. El pago entra a la
 * cuenta de PideAca y la liquidación al comercio sigue siendo manual.
 * El split automático (OAuth por comercio) queda para una etapa posterior
 * sin cambiar el modelo de cobros.
 */
class MercadoPagoGateway
{
    public function configured(): bool
    {
        return (bool) config('services.mercadopago.access_token');
    }

    public static function oauthConfigured(): bool
    {
        return (bool) config('services.mercadopago.app_id')
            && (bool) config('services.mercadopago.client_secret');
    }

    /**
     * URL de autorización OAuth (Marketplace): el comercio conecta SU
     * cuenta de Mercado Pago para cobrar directo con split automático.
     */
    public static function authorizeUrl(string $state): string
    {
        $redirect = route('checkout.mp.seller-callback');

        return 'https://auth.mercadopago.com/authorization'
            .'?client_id='.urlencode((string) config('services.mercadopago.app_id'))
            .'&response_type=code'
            .'&platform_id=mp'
            .'&redirect_uri='.urlencode($redirect)
            .'&state='.urlencode($state);
    }

    /**
     * Canjea el code de OAuth por tokens del vendedor. Devuelve el JSON
     * de MP (access_token, refresh_token, public_key, user_id...) o null.
     */
    public function exchangeCode(string $code): ?array
    {
        $response = Http::acceptJson()->asForm()->post($this->base().'/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => (string) config('services.mercadopago.app_id'),
            'client_secret' => (string) config('services.mercadopago.client_secret'),
            'code' => $code,
            'redirect_uri' => route('checkout.mp.seller-callback'),
        ]);

        if (! $response->successful()) {
            return null;
        }

        return $response->json();
    }

    /**
     * Renueva el access token del vendedor con su refresh token.
     */
    public function refreshAccessToken(string $refreshToken): ?array
    {
        $response = Http::acceptJson()->asForm()->post($this->base().'/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => (string) config('services.mercadopago.app_id'),
            'client_secret' => (string) config('services.mercadopago.client_secret'),
            'refresh_token' => $refreshToken,
        ]);

        if (! $response->successful()) {
            return null;
        }

        return $response->json();
    }

    protected function base(): string
    {
        return rtrim((string) config('services.mercadopago.base_url', 'https://api.mercadopago.com'), '/');
    }

    protected function token(): string
    {
        return (string) config('services.mercadopago.access_token');
    }

    /**
     * Crea una preferencia de Checkout Pro. Con $token del vendedor y
     * $applicationFee (comisión PideAca) el pago va directo al vendedor
     * y MP descuenta solo la comisión (split automático). Sin ellos,
     * recauda la cuenta de PideAca (requiere liquidación manual).
     *
     * @param  array{title:string, amount:float, currency:string, external_reference:string, back_urls:array{success?:string,failure?:string,pending?:string}, notification_url:string, expires?:bool}  $data
     */
    public function createPreference(array $data, ?string $token = null, ?float $applicationFee = null): array
    {
        $payload = [
            'items' => [[
                'title' => mb_substr($data['title'], 0, 255),
                'quantity' => 1,
                'currency_id' => $data['currency'],
                'unit_price' => round((float) $data['amount'], 2),
            ]],
            'external_reference' => $data['external_reference'],
            'back_urls' => array_filter([
                'success' => $data['back_urls']['success'] ?? null,
                'failure' => $data['back_urls']['failure'] ?? null,
                'pending' => $data['back_urls']['pending'] ?? null,
            ]),
            'auto_return' => 'approved',
            'notification_url' => $data['notification_url'],
        ];

        if ($applicationFee !== null && $applicationFee > 0 && $applicationFee < (float) $data['amount']) {
            $payload['application_fee'] = round($applicationFee, 2);
        }

        if ($data['expires'] ?? true) {
            $payload['expires'] = true;
            $payload['expiration_date_to'] = now()->addDay()->toIso8601String();
        }

        $response = Http::withToken($token ?? $this->token())
            ->acceptJson()
            ->post($this->base().'/checkout/preferences', $payload);

        if (! $response->successful()) {
            throw new \RuntimeException(
                'Mercado Pago rechazó la preferencia: '.$response->status()
            );
        }

        $json = $response->json();

        return [
            'id' => $json['id'] ?? null,
            'init_point' => $json['init_point'] ?? $json['sandbox_init_point'] ?? null,
        ];
    }

    /**
     * Trae un pago por id (para confirmar por webhook o por retorno).
     * Con token del vendedor para pagos con split (el pago vive en su
     * cuenta); sin token usa el de la app recaudadora.
     */
    public function getPayment(string|int $paymentId, ?string $token = null): ?array
    {
        $bearer = $token ?? $this->token();
        if ($bearer === '') {
            return null;
        }

        try {
            $response = Http::withToken($bearer)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->get($this->base().'/v1/payments/'.$paymentId);
        } catch (ConnectionException $e) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        return $response->json();
    }

    /**
     * Reembolsa un pago de MP (total o parcial). Devuelve el JSON de MP o null.
     * Con token del vendedor para pagos con split; sin token usa la app.
     */
    public function refundPayment(string|int $paymentId, ?float $amount = null, ?string $token = null): ?array
    {
        $payload = $amount !== null && $amount > 0 ? ['amount' => round($amount, 2)] : [];

        $response = Http::withToken($token ?? $this->token())
            ->acceptJson()
            ->post($this->base().'/v1/payments/'.$paymentId.'/refunds', $payload);

        if (! $response->successful()) {
            return null;
        }

        return $response->json();
    }

    /**
     * Crea un payout (lote con una transferencia bancaria) hacia un CBU/CVU/alias.
     * Formato oficial MLA: POST /v1/payouts con transactions[] type=account.
     *
     * @param  array{amount:float,currency:string,description:string,holder:string,cbu?:string,alias?:string,document_type?:string,document_number?:string,bank_id?:string,branch?:string,account_type?:string}  $data
     * @return array{ok:bool,id:?string,status:?string,raw:array|string|null,http_status:int}
     */
    public function createPayout(array $data, string $idempotencyKey): array
    {
        $reference = substr(preg_replace('/[^A-Za-z0-9_-]/', '', $idempotencyKey) ?: 'payout', 0, 50);
        $description = $this->cleanPayoutDescription($data['description'] ?? 'Liquidacion PideAca');

        $account = array_filter([
            // En MLA el CBU/CVU de 22 dígitos va en "number"; el alias en "alias".
            'number' => ! empty($data['cbu']) ? preg_replace('/\D+/', '', (string) $data['cbu']) : null,
            'alias' => empty($data['cbu']) && ! empty($data['alias']) ? (string) $data['alias'] : null,
            'owner_type' => $data['document_type'] ?? null,
            'owner_value' => $data['document_number'] ?? null,
            'bank_id' => $data['bank_id'] ?? null,
            'branch' => $data['branch'] ?? null,
            'account_type' => $data['account_type'] ?? null,
            'holder' => $data['holder'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $payload = [
            'external_reference' => $reference,
            'description' => $description,
            'transactions' => [[
                'external_reference' => $reference,
                'type' => 'account',
                'description' => $description,
                'account' => $account,
                'amount' => [
                    'currency' => (string) ($data['currency'] ?? 'ARS'),
                    'value' => number_format(round((float) $data['amount'], 2), 2, '.', ''),
                ],
            ]],
        ];

        try {
            $response = Http::withToken($this->token())
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(20)
                ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
                ->post($this->base().'/v1/payouts', $payload);
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'id' => null,
                'status' => null,
                'raw' => ['message' => 'Mercado Pago no respondió a tiempo o falló la conexión: '.$e->getMessage()],
                'http_status' => 0,
                'error' => 'connection_error',
            ];
        }

        $json = $response->json();
        $id = is_array($json) ? ($json['id'] ?? null) : null;
        $status = is_array($json) ? ($json['status'] ?? null) : null;

        return [
            'ok' => $response->successful() && $id,
            'id' => $id ? (string) $id : null,
            'status' => $status ? (string) $status : null,
            'raw' => $json ?? $response->body(),
            'http_status' => $response->status(),
        ];
    }

    /**
     * MP exige descripción sin puntuación: solo letras, números, guiones,
     * guiones bajos y espacios.
     */
    private function cleanPayoutDescription(string $text): string
    {
        $text = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ'],
            ['a', 'e', 'i', 'o', 'u', 'n', 'A', 'E', 'I', 'O', 'U', 'N'],
            $text
        );
        $text = preg_replace('/[^A-Za-z0-9 _-]+/', ' ', $text) ?? '';
        $text = preg_replace('/\s+/', ' ', trim($text)) ?? '';

        return mb_substr($text ?: 'Liquidacion PideAca', 0, 255);
    }

    /**
     * Consulta el estado de un payout por id.
     */
    public function getPayout(string|int $payoutId): ?array
    {
        try {
            $response = Http::withToken($this->token())
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(20)
                ->get($this->base().'/v1/payouts/'.$payoutId);
        } catch (ConnectionException $e) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        return $response->json();
    }

    /**
     * Consulta las transacciones de un lote de payout.
     */
    public function getPayoutTransactions(string|int $payoutId): ?array
    {
        try {
            $response = Http::withToken($this->token())
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(20)
                ->get($this->base().'/v1/payouts/'.$payoutId.'/transactions');
        } catch (ConnectionException $e) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        return $response->json();
    }

    /**
     * Busca en Mercado Pago los pagos de una external_reference ("charge:{id}").
     * Se usa para acreditar al instante cuando vuelve el cliente o consulta
     * el estado, sin esperar la llegada del webhook.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchPaymentsByExternalReference(string $externalReference, ?string $token = null): array
    {
        $bearer = $token ?? $this->token();
        if ($bearer === '') {
            return [];
        }

        try {
            $response = Http::withToken($bearer)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->get($this->base().'/v1/payments/search', [
                    'external_reference' => $externalReference,
                    'sort' => 'date_created',
                    'criteria' => 'desc',
                ]);
        } catch (ConnectionException $e) {
            return [];
        }

        if (! $response->successful()) {
            return [];
        }

        $results = $response->json('results');

        return is_array($results) ? $results : [];
    }

    /**
     * Verifica la firma HMAC del webhook de Mercado Pago.
     * x-signature: "ts=...,v1=..." ; x-request-id: <uuid>.
     * Mensaje: "id:<data.id>;request-id:<x-request-id>;ts:<ts>;".
     */
    public static function validSignature(?string $xSignature, ?string $xRequestId, string $dataId, ?string $secret = null): bool
    {
        $secret ??= (string) config('services.mercadopago.webhook_secret');

        if (! $xSignature || ! $xRequestId || $secret === '') {
            return false;
        }

        $ts = null;
        $hash = null;

        foreach (explode(',', $xSignature) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, null);

            if ($k === 'ts') {
                $ts = $v;
            } elseif ($k === 'v1') {
                $hash = $v;
            }
        }

        if (! $ts || ! $hash) {
            return false;
        }

        $manifest = "id:{$dataId};request-id:{$xRequestId};ts:{$ts};";
        $expected = hash_hmac('sha256', $manifest, $secret);

        return hash_equals(strtolower($expected), strtolower(trim($hash)));
    }
}
