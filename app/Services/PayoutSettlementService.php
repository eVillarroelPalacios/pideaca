<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\PayoutAccount;
use App\Models\ServiceOrder;
use App\Models\Settlement;
use App\Models\SettlementItem;
use App\Models\User;
use App\Support\FeeCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Liquidaciones a prestadores por cobros Mercado Pago recaudados por PideAca.
 *
 * Agrupa cobros MP verificados de pedidos finalizados que aún no fueron
 * liquidados, recalcula la comisión vigente y ejecuta/registro la transferencia.
 */
class PayoutSettlementService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly MercadoPagoGateway $gateway
    ) {
    }

    /**
     * Resumen de KPIs + filas agrupadas por prestador.
     *
     * @param array{q?:string,sector?:string,status?:string,period?:string,days?:int} $filters
     */
    public function summary(array $filters = []): array
    {
        $rows = $this->buildRows($filters);

        // KPIs sobre pendientes de pago (lo que falta liquidar), sin filtro de estado
        // para que las tarjetas siempre muestren el panorama real; el filtro de estado
        // solo afecta la tabla.
        $pendingRows = $this->buildRows(array_merge($filters, ['status' => 'pending']));

        $totalGross = (float) $pendingRows->sum('gross');
        $totalFee = (float) $pendingRows->sum('fee');
        $totalNet = (float) $pendingRows->sum('net');
        $countTx = (int) $pendingRows->sum('tx_count');

        $hogar = $pendingRows->where('sector', 'hogar');
        $comercio = $pendingRows->where('sector', 'comercio');

        $kpis = [
            'total_gross' => round($totalGross, 2),
            'total_gross_count' => $countTx,
            'total_fee' => round($totalFee, 2),
            'total_net_pending' => round($totalNet, 2),
            'hogar_providers' => $hogar->pluck('provider_id')->unique()->count(),
            'hogar_gross' => round((float) $hogar->sum('gross'), 2),
            'hogar_count' => (int) $hogar->sum('tx_count'),
            'comercio_providers' => $comercio->pluck('provider_id')->unique()->count(),
            'comercio_gross' => round((float) $comercio->sum('gross'), 2),
            'comercio_count' => (int) $comercio->sum('tx_count'),
            'currency' => 'ARS',
        ];

        return [
            'kpis' => $kpis,
            'rows' => $rows->values()->all(),
        ];
    }

    /**
     * Exporta CSV del detalle (una fila por operación incluida).
     */
    public function export(array $filters = []): string
    {
        $rows = $this->buildRows($filters);
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Prestador', 'Sector', 'Servicios/Pedidos', 'ID Operación MP', 'Fecha',
            'Cliente', 'Total Recaudado', 'Comisión PideAca', 'Neto a Transferir',
            'CBU/CVU', 'Alias', 'Estado',
        ]);

        foreach ($rows as $row) {
            foreach ($row['items'] as $item) {
                fputcsv($out, [
                    $row['provider_name'],
                    $row['sector_label'],
                    $row['items_label'],
                    $item['mp_id'],
                    $item['date'],
                    $item['client'],
                    number_format((float) $item['gross'], 2, '.', ''),
                    number_format((float) $item['fee'], 2, '.', ''),
                    number_format((float) $item['net'], 2, '.', ''),
                    $row['cbu'],
                    $row['alias'],
                    $row['status_label'],
                ]);
            }
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return (string) $csv;
    }

    /**
     * Crea liquidaciones y dispara payout MP por cada prestador seleccionado.
     *
     * @param  array<int>  $providerIds
     * @return array{settlements:array,errors:array}
     */
    public function settleMany(array $providerIds, array $filters, ?User $actor = null): array
    {
        $providerIds = array_values(array_unique(array_map('intval', $providerIds)));

        // Incluye pendientes de pago y también liquidaciones rechazadas por MP
        // (reintento seguro: MP rechazó el payout, no existe payout_id en curso).
        $rows = $this->buildRows(array_merge($filters, ['status' => 'all']))
            ->whereIn('provider_id', $providerIds)
            ->filter(fn ($row) => $this->isRetryableRow($row))
            ->values();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages([
                'providers' => 'No hay cobros con neto a transferir para los prestadores seleccionados.',
            ]);
        }

        $settlements = [];
        $errors = [];

        foreach ($rows as $row) {
            try {
                $settlements[] = $this->settleRow($row, $actor);
            } catch (\Throwable $e) {
                $errors[] = [
                    'provider_id' => $row['provider_id'],
                    'provider_name' => $row['provider_name'],
                    'message' => $e instanceof ValidationException
                        ? $e->validator->errors()->first()
                        : $e->getMessage(),
                ];
            }
        }

        return ['settlements' => $settlements, 'errors' => $errors];
    }

    public function settleRow(array $row, ?User $actor = null): array
    {
        $beneficiary = User::findOrFail((int) $row['user_id']);
        $chargeIds = array_map(fn ($i) => (int) $i['charge_id'], $row['items']);
        $isRetry = false;

        $settlement = DB::transaction(function () use ($beneficiary, $row, $chargeIds, $actor, &$isRetry) {
            $charges = Charge::whereIn('id', $chargeIds)
                ->where('status', Charge::STATUS_VERIFIED)
                ->lockForUpdate()
                ->get();

            if ($charges->isEmpty()) {
                throw ValidationException::withMessages(['charges' => 'No hay cobros verificados para liquidar.']);
            }

            $alreadyQuery = SettlementItem::where('reference_type', 'charge')
                ->whereIn('reference_id', $charges->pluck('id')->all())
                ->whereHas('settlement', fn ($q) => $q->where('status', '!=', Settlement::STATUS_CANCELLED));

            // Permite reintentar una liquidación rechazada por MP (sin payout_id).
            $retrySettlementId = $this->retrySettlementIdFromRow($row);
            if ($retrySettlementId) {
                $alreadyQuery->where('settlement_id', '!=', $retrySettlementId);
            }
            $already = $alreadyQuery->exists();
            if ($already) {
                throw ValidationException::withMessages(['charges' => 'Alguno de esos cobros ya está en otra liquidación.']);
            }

            // Seguridad: pertenencia.
            foreach ($charges as $charge) {
                $ownerUserId = $this->billing->resolveOwnerUserId((string) $charge->order_type, (int) $charge->order_id);
                if ($ownerUserId !== (int) $beneficiary->id) {
                    throw ValidationException::withMessages(['charges' => 'El cobro #'.$charge->id.' no pertenece al beneficiario.']);
                }
            }

            $gross = round((float) $row['gross'], 2);
            $fee = round((float) $row['fee'], 2);
            $net = round(max(0, $gross - $fee), 2);

            if ($net <= 0) {
                throw ValidationException::withMessages([
                    'net' => 'El neto a liquidar es $0; no se envía transferencia.',
                ]);
            }

            if ($retrySettlementId) {
                $existing = Settlement::whereKey($retrySettlementId)
                    ->where('user_id', $beneficiary->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing && $this->isRetryableSettlement($existing)) {
                    $isRetry = true;
                    $existing->update([
                        'currency' => $row['currency'] ?? $existing->currency,
                        'gross' => $gross,
                        'fee' => $fee,
                        'net' => $net,
                        'status' => Settlement::STATUS_PENDING,
                        'payout_status' => 'pending',
                        'payout_id' => null,
                        'payout_at' => null,
                        'paid_at' => null,
                        'payout_reference' => null,
                        'notes' => $this->mergePayoutDetailNote(
                            $existing->notes,
                            'Reintento de transferencia a MP solicitado '.now()->format('Y-m-d H:i:s').'.'
                        ),
                    ]);

                    return $existing->fresh(['items', 'user:id,name,email']);
                }
            }

            $settlement = Settlement::create([
                'user_id' => $beneficiary->id,
                'currency' => $row['currency'] ?? 'ARS',
                'gross' => $gross,
                'fee' => $fee,
                'net' => $net,
                'status' => Settlement::STATUS_PENDING,
                'created_by' => $actor?->id,
                'notes' => 'Liquidación automática '.($row['sector_label'] ?? '').' - '.count($chargeIds).' operación(es).',
            ]);

            foreach ($charges as $c) {
                // Monto del item = monto bruto del cargo.
                $item = collect($row['items'])->firstWhere('charge_id', (int) $c->id);
                SettlementItem::create([
                    'settlement_id' => $settlement->id,
                    'reference_type' => 'charge',
                    'reference_id' => $c->id,
                    'amount' => (float) ($item['gross'] ?? $c->amount),
                ]);
            }

            return $settlement->fresh(['items', 'user:id,name,email']);
        });

        // Disparo de payout fuera de la transacción de creación.
        $idempotency = $isRetry
            ? 'settlement-'.$settlement->id.'-r'.now()->format('YmdHis').'-'.bin2hex(random_bytes(2))
            : null;
        $payoutResult = $this->dispatchPayout($settlement, $row, $idempotency);

        return [
            'settlement' => $settlement->fresh(['items', 'user:id,name,email']),
            'payout' => $payoutResult,
        ];
    }

    private function isRetryableRow(array $row): bool
    {
        if ((float) ($row['net'] ?? 0) <= 0) {
            return false;
        }

        $status = (string) ($row['status'] ?? '');
        if ($status === 'pending_payment') {
            return true;
        }

        return $status === 'processing'
            && (string) ($row['payout_status'] ?? '') === 'rejected'
            && empty($row['payout_id'])
            && ! empty($row['settlement_id']);
    }

    private function retrySettlementIdFromRow(array $row): ?int
    {
        $id = (int) ($row['settlement_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        if ((string) ($row['status'] ?? '') !== 'processing') {
            return null;
        }
        if ((string) ($row['payout_status'] ?? '') !== 'rejected') {
            return null;
        }
        if (! empty($row['payout_id'])) {
            return null;
        }

        return $id;
    }

    private function isRetryableSettlement(Settlement $settlement): bool
    {
        return $settlement->status === Settlement::STATUS_PROCESSING
            && (string) $settlement->payout_status === 'rejected'
            && empty($settlement->payout_id);
    }

    private function dispatchPayout(Settlement $settlement, array $row, ?string $idempotencyOverride = null): array
    {
        $account = $this->resolvePayoutAccount((int) $settlement->user_id, (string) $settlement->currency);
        if (! $account) {
            $msg = 'Sin cuenta de cobro configurada. La liquidación quedó en proceso para transferencia manual.';
            $settlement->update([
                'status' => Settlement::STATUS_PROCESSING,
                'payout_status' => 'pending',
                'notes' => $this->mergePayoutDetailNote($settlement->notes, $msg),
            ]);
            $this->logPayout('warning', 'payout.preflight_manual', ['settlement_id' => $settlement->id, 'reason' => 'no_account']);

            return ['ok' => false, 'status' => 'pending', 'message' => $msg];
        }

        $destination = $account->cbu ?: $account->alias_cbu ?: $account->iban ?: $account->account_ref;
        if (! $destination) {
            $msg = 'La cuenta de cobro no tiene CBU/CVU/alias. La liquidación quedó en proceso para pago manual.';
            $settlement->update([
                'status' => Settlement::STATUS_PROCESSING,
                'payout_status' => 'pending',
                'notes' => $this->mergePayoutDetailNote($settlement->notes, $msg),
            ]);
            $this->logPayout('warning', 'payout.preflight_manual', ['settlement_id' => $settlement->id, 'reason' => 'no_destination']);

            return ['ok' => false, 'status' => 'pending', 'message' => $msg];
        }

        if (! $this->gateway->configured()) {
            $msg = 'Mercado Pago no está configurado (sin access token). La liquidación quedó en proceso para pago manual.';
            $settlement->update([
                'status' => Settlement::STATUS_PROCESSING,
                'payout_status' => 'pending',
                'notes' => $this->mergePayoutDetailNote($settlement->notes, $msg),
            ]);
            $this->logPayout('warning', 'payout.preflight_manual', ['settlement_id' => $settlement->id, 'reason' => 'mp_not_configured']);

            return ['ok' => false, 'status' => 'pending', 'message' => $msg];
        }

        // En reintentos se usa una clave nueva: MP podría haber cacheado el
        // rechazo anterior con la clave original aunque el usuario haya
        // corregido los datos bancarios.
        $idempotency = $idempotencyOverride ?: ('settlement-'.$settlement->id);
        try {
            $result = $this->gateway->createPayout([
                'amount' => (float) $settlement->net,
                'currency' => (string) $settlement->currency,
                'description' => 'Liquidación PideAca #'.$settlement->id.' - '.($row['provider_name'] ?? 'Prestador'),
                'holder' => (string) ($account->holder_name ?: $settlement->user?->name ?: 'Prestador'),
                'cbu' => $account->cbu,
                'alias' => $account->alias_cbu,
                'document_type' => $account->document_type,
                'document_number' => $account->document_number,
                'bank_id' => $account->mp_bank_id,
                'branch' => $account->branch,
                'account_type' => $account->account_type,
            ], $idempotency);
        } catch (\Throwable $e) {
            $result = [
                'ok' => false,
                'id' => null,
                'status' => null,
                'raw' => ['message' => $e->getMessage()],
                'http_status' => 0,
                'error' => 'connection_error',
            ];
        }

        // Sin respuesta de MP (timeout / conexión): NO asumir rechazo porque MP
        // pudo haber recibido el payout. Queda marcado como "timeout" para
        // revisar en MP antes de cualquier pago manual.
        if ((int) ($result['http_status'] ?? 0) === 0 || ($result['error'] ?? null) === 'connection_error') {
            $detail = 'Sin respuesta de Mercado Pago (timeout/conexión). Verificá en MP la referencia '.$idempotency.' antes de hacer un pago manual.';
            $msg = 'Mercado Pago no respondió a tiempo. La liquidación quedó En Proceso (Sin respuesta de MP). Antes de usar Pago manual, verificá en MP si existe la referencia '.$idempotency.' o tocá Sync MP más tarde.';
            $settlement->update([
                'status' => Settlement::STATUS_PROCESSING,
                'payout_status' => 'timeout',
                'payout_at' => now(),
                'notes' => $this->mergePayoutDetailNote($settlement->notes, $detail),
            ]);
            $this->logPayout('error', 'payout.timeout', [
                'settlement_id' => $settlement->id,
                'idempotency_key' => $idempotency,
                'raw' => $this->encodeRaw($result['raw'] ?? null),
            ]);

            return ['ok' => false, 'status' => 'timeout', 'http_status' => 0, 'message' => $msg];
        }

        if ($result['ok']) {
            $payoutStatus = mb_substr((string) ($result['status'] ?? 'created'), 0, 20) ?: 'created';
            $isApproved = in_array($payoutStatus, ['completed', 'approved', 'accredited'], true);
            $detail = $isApproved
                ? 'Payout MP #'.$result['id'].' acreditado automáticamente.'
                : 'Payout MP #'.$result['id'].' aceptado por MP (estado '.$payoutStatus.'). Esperando acreditación.';
            $settlement->update([
                'status' => $isApproved ? Settlement::STATUS_PAID : Settlement::STATUS_PROCESSING,
                'payout_id' => $result['id'],
                'payout_status' => $payoutStatus,
                'payout_at' => now(),
                'paid_at' => $isApproved ? now() : null,
                'payout_reference' => $result['id'],
                'notes' => $this->mergePayoutDetailNote($settlement->notes, $detail),
            ]);

            if ($isApproved) {
                $this->ensurePayoutLedger($settlement, 'Payout MP #'.$result['id'].' liquidación #'.$settlement->id);
            }

            $this->logPayout('info', 'payout.accepted', [
                'settlement_id' => $settlement->id,
                'payout_id' => $result['id'],
                'payout_status' => $payoutStatus,
                'net' => (float) $settlement->net,
                'http_status' => $result['http_status'],
                'raw' => $this->encodeRaw($result['raw'] ?? null),
            ]);

            return [
                'ok' => true,
                'status' => $payoutStatus,
                'payout_id' => $result['id'],
                'message' => $isApproved
                    ? 'Transferencia acreditada por Mercado Pago (payout #'.$result['id'].').'
                    : 'Mercado Pago recibió la transferencia (payout #'.$result['id'].'). Queda en proceso de acreditación; se confirma solo con Sync MP o la tarea automática.',
            ];
        }

        // MP respondió con error (403, 400, etc.): rechazo explícito.
        $mpError = $this->extractMpErrorMessage($result);
        $msg = 'Mercado Pago rechazó la transferencia: '.$mpError.' Podés usar Pago manual con comprobante.';
        $settlement->update([
            'status' => Settlement::STATUS_PROCESSING,
            'payout_status' => 'rejected',
            'payout_at' => now(),
            'notes' => $this->mergePayoutDetailNote($settlement->notes, 'MP HTTP '.$result['http_status'].': '.$mpError),
        ]);
        $this->logPayout('error', 'payout.rejected', [
            'settlement_id' => $settlement->id,
            'http_status' => $result['http_status'],
            'message' => $mpError,
            'raw' => $this->encodeRaw($result['raw'] ?? null),
        ]);

        return [
            'ok' => false,
            'status' => 'rejected',
            'http_status' => $result['http_status'],
            'message' => $msg,
            'raw' => $result['raw'] ?? null,
        ];
    }

    public function syncPayout(Settlement $settlement): array
    {
        if (! $settlement->payout_id) {
            return ['ok' => false, 'message' => 'La liquidación no tiene payout de Mercado Pago para consultar.'];
        }

        try {
            $mp = $this->gateway->getPayout($settlement->payout_id);
            $transactions = $mp ? $this->gateway->getPayoutTransactions($settlement->payout_id) : null;
        } catch (\Throwable $e) {
            $this->logPayout('error', 'payout.sync_exception', [
                'settlement_id' => $settlement->id,
                'payout_id' => $settlement->payout_id,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'message' => 'Error al consultar Mercado Pago: '.$e->getMessage()];
        }

        if (! $mp) {
            $this->logPayout('warning', 'payout.sync_no_response', [
                'settlement_id' => $settlement->id,
                'payout_id' => $settlement->payout_id,
            ]);

            return ['ok' => false, 'message' => 'No se pudo consultar el payout en Mercado Pago (sin respuesta o error de MP). Reintentá en unos minutos.'];
        }

        $status = (string) ($mp['status'] ?? '');
        $txItems = is_array($transactions) ? ($transactions['transactions'] ?? []) : [];
        $txStatuses = collect(is_array($txItems) ? $txItems : [])
            ->map(fn ($tx) => [
                'status' => (string) ($tx['status'] ?? ''),
                'detail' => (string) ($tx['status_detail'] ?? ''),
            ])->values()->all();

        $isApproved = in_array($status, ['completed', 'approved', 'accredited'], true)
            || collect($txStatuses)->contains(fn ($tx) => in_array($tx['status'], ['success', 'approved'], true) || $tx['detail'] === 'accredited');
        $isRejected = in_array($status, ['rejected', 'canceled', 'cancelled', 'error', 'failed'], true)
            && ! $isApproved
            && (empty($txStatuses) || collect($txStatuses)->every(fn ($tx) => in_array($tx['status'], ['error', 'canceled', 'cancelled', 'rejected'], true)));

        if ($isApproved) {
            $payoutStatus = mb_substr($status ?: 'completed', 0, 20);
            $detail = 'MP confirmó acreditación del payout #'.$settlement->payout_id.'.';
        } elseif ($isRejected) {
            $payoutStatus = 'rejected';
            $firstDetail = $txStatuses[0]['detail'] ?? '';
            $detail = 'MP rechazó o canceló el payout #'.$settlement->payout_id.($firstDetail !== '' ? ' ('.$firstDetail.')' : '').'. Podés usar Pago manual.';
        } else {
            $payoutStatus = mb_substr($status ?: ($settlement->payout_status ?: 'pending'), 0, 20);
            $txInfo = collect($txStatuses)->map(fn ($tx) => trim($tx['status'].' '.$tx['detail']))->filter()->implode(', ');
            $detail = 'MP sigue procesando el payout #'.$settlement->payout_id.' (estado '.$payoutStatus.($txInfo !== '' ? ' · '.$txInfo : '').').';
        }

        $alreadyPaid = $settlement->status === Settlement::STATUS_PAID;
        $newStatus = ($isApproved || $alreadyPaid) ? Settlement::STATUS_PAID : Settlement::STATUS_PROCESSING;
        $newPayoutStatus = ($alreadyPaid && ! $isApproved) ? ($settlement->payout_status ?: $payoutStatus) : $payoutStatus;

        $settlement->update([
            'payout_status' => mb_substr((string) $newPayoutStatus, 0, 20),
            'status' => $newStatus,
            'paid_at' => $newStatus === Settlement::STATUS_PAID ? ($settlement->paid_at ?: now()) : null,
            'notes' => $this->mergePayoutDetailNote($settlement->notes, $detail),
        ]);

        if ($newStatus === Settlement::STATUS_PAID) {
            $this->ensurePayoutLedger($settlement, 'Payout MP #'.$settlement->payout_id.' liquidación #'.$settlement->id);
        }

        $this->logPayout('info', 'payout.synced', [
            'settlement_id' => $settlement->id,
            'payout_id' => $settlement->payout_id,
            'mp_status' => $status,
            'tx' => $txStatuses,
            'result_status' => $newStatus,
            'raw' => $this->encodeRaw($mp),
        ]);

        if ($newStatus === Settlement::STATUS_PAID) {
            $message = $isApproved
                ? 'Mercado Pago confirmó la acreditación. Liquidación #'.$settlement->id.' marcada como Liquidado.'
                : 'La liquidación #'.$settlement->id.' ya estaba marcada como Liquidado (se mantiene pagada).';
        } elseif ($isRejected) {
            $message = 'Mercado Pago rechazó o canceló el payout #'.$settlement->payout_id.'. Revisá el detalle en la tabla y usá Pago manual si corresponde.';
        } else {
            $message = 'Mercado Pago todavía está procesando la transferencia (payout #'.$settlement->payout_id.' · estado: '.$payoutStatus.'). Se actualizará solo con la tarea automática o podés volver a tocar Sync MP más tarde.';
        }

        return [
            'ok' => true,
            'status' => $status,
            'payout_status' => $payoutStatus,
            'approved' => $isApproved,
            'message' => $message,
            'settlement' => $settlement->fresh(['items', 'user:id,name,email']),
        ];
    }

    /**
     * Sincroniza liquidaciones en proceso que ya tienen payout_id en MP.
     * Usado por el comando `php artisan payouts:sync`.
     */
    public function syncPendingPayouts(int $limit = 50, bool $dryRun = false): array
    {
        $limit = max(1, min(500, $limit));
        $items = Settlement::query()
            ->where('status', Settlement::STATUS_PROCESSING)
            ->whereNotNull('payout_id')
            ->where('payout_id', '!=', '')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $summary = [
            'checked' => 0,
            'paid' => 0,
            'processing' => 0,
            'rejected' => 0,
            'errors' => 0,
            'dry_run' => $dryRun,
            'rows' => [],
        ];

        foreach ($items as $settlement) {
            $summary['checked']++;
            if ($dryRun) {
                $summary['rows'][] = [
                    'id' => $settlement->id,
                    'payout_id' => $settlement->payout_id,
                    'payout_status' => $settlement->payout_status,
                    'net' => (float) $settlement->net,
                    'result' => 'dry-run',
                ];
                continue;
            }

            try {
                $res = $this->syncPayout($settlement);
            } catch (\Throwable $e) {
                $this->logPayout('error', 'payout.sync_batch_exception', [
                    'settlement_id' => $settlement->id,
                    'error' => $e->getMessage(),
                ]);
                $res = ['ok' => false, 'message' => $e->getMessage()];
            }

            $fresh = $settlement->fresh();
            $state = 'error';
            if (($res['ok'] ?? false) && $fresh) {
                if ($fresh->status === Settlement::STATUS_PAID) {
                    $state = 'paid';
                    $summary['paid']++;
                } elseif ($fresh->payout_status === 'rejected') {
                    $state = 'rejected';
                    $summary['rejected']++;
                } else {
                    $state = 'processing';
                    $summary['processing']++;
                }
            } else {
                $summary['errors']++;
            }

            $summary['rows'][] = [
                'id' => $settlement->id,
                'payout_id' => $settlement->payout_id,
                'result' => $state,
                'message' => $res['message'] ?? null,
            ];
        }

        return $summary;
    }

    private function ensurePayoutLedger(Settlement $settlement, string $description): void
    {
        $exists = LedgerEntry::where('reference_type', 'settlement')
            ->where('reference_id', $settlement->id)
            ->where('type', LedgerEntry::TYPE_PAYOUT)
            ->exists();
        if ($exists) {
            return;
        }

        LedgerEntry::create([
            'user_id' => $settlement->user_id,
            'type' => LedgerEntry::TYPE_PAYOUT,
            'currency' => $settlement->currency,
            'amount' => -$settlement->net,
            'reference_type' => 'settlement',
            'reference_id' => $settlement->id,
            'description' => $description,
        ]);
    }

    private function extractMpErrorMessage(array $result): string
    {
        $raw = $result['raw'] ?? null;
        $parts = [];
        if (is_array($raw)) {
            foreach (['message', 'error'] as $key) {
                if (! empty($raw[$key]) && is_string($raw[$key])) {
                    $parts[] = $raw[$key];
                }
            }
            $cause = $raw['cause'] ?? null;
            if (is_array($cause)) {
                foreach ($cause as $c) {
                    if (is_string($c) && trim($c) !== '') {
                        $parts[] = trim($c);
                    } elseif (is_array($c)) {
                        $desc = $c['description'] ?? ($c['message'] ?? null);
                        $code = $c['code'] ?? null;
                        if ($desc) {
                            $parts[] = ($code ? '['.$code.'] ' : '').$desc;
                        } elseif ($code) {
                            $parts[] = (string) $code;
                        }
                    }
                }
            }
        } elseif (is_string($raw) && trim($raw) !== '') {
            $parts[] = trim($raw);
        }

        $parts = array_values(array_unique(array_filter($parts)));
        $text = $parts ? implode(' | ', $parts) : ('sin detalle (HTTP '.($result['http_status'] ?? 0).')');

        return mb_substr($text, 0, 350);
    }

    private function mergePayoutDetailNote(?string $notes, ?string $detail): ?string
    {
        $base = trim((string) preg_replace('/\n?\[MP\][^\n]*/', '', (string) $notes));
        $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $detail)));
        if ($clean === '') {
            return $base !== '' ? $base : null;
        }

        $line = '[MP] '.mb_substr($clean, 0, 500);

        return $base !== '' ? $base."\n".$line : $line;
    }

    private function extractPayoutDetail(?string $notes): ?string
    {
        if (! $notes) {
            return null;
        }
        if (preg_match('/\[MP\]\s*([^\n]+)/', (string) $notes, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    private function encodeRaw($raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $str = is_string($raw) ? $raw : (string) json_encode($raw, JSON_UNESCAPED_UNICODE);

        return mb_substr($str, 0, 2500);
    }

    private function logPayout(string $level, string $event, array $context = []): void
    {
        try {
            Log::build([
                'driver' => 'single',
                'path' => storage_path('logs/payouts.log'),
                'level' => 'debug',
            ])->log($level, $event, $context);
        } catch (\Throwable $e) {
            // El log nunca debe frenar una liquidación o sincronización.
        }
    }

    private function resolvePayoutAccount(int $userId, string $currency): ?PayoutAccount
    {
        return PayoutAccount::where('user_id', $userId)
            ->where('is_active', true)
            ->where(function ($q) use ($currency) {
                $q->where('currency', $currency)->orWhereNull('currency');
            })
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Construye filas agrupadas por prestador+sector.
     */
    public function buildRows(array $filters = []): Collection
    {
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $sectorFilter = (string) ($filters['sector'] ?? 'all'); // all|hogar|comercio
        $statusFilter = (string) ($filters['status'] ?? 'all'); // all|pending|processing|paid
        $period = (string) ($filters['period'] ?? '30'); // 7|30|90|month|all

        [$from, $to] = $this->periodRange($period);

        $charges = Charge::query()
            ->where('method', Charge::METHOD_MERCADOPAGO)
            ->where('status', Charge::STATUS_VERIFIED)
            ->where(function ($qq) {
                $qq->whereNull('refunded_amount')->orWhere('refunded_amount', 0);
            })
            ->when($from, fn ($qq) => $qq->where('created_at', '>=', $from))
            ->when($to, fn ($qq) => $qq->where('created_at', '<=', $to))
            ->orderByDesc('id')
            ->get();

        if ($charges->isEmpty()) {
            return collect();
        }

        $orderIds = $charges->where('order_type', 'order')->pluck('order_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $serviceOrderIds = $charges->where('order_type', 'service_order')->pluck('order_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

        $orders = Order::with(['provider:id,user_id,business_name,banner_image', 'user:id,name,email'])
            ->whereIn('id', $orderIds ?: [0])
            ->get()
            ->keyBy('id');
        $serviceOrders = ServiceOrder::with(['merchant:id,user_id,business_name,banner_image', 'customer:id,name,email'])
            ->whereIn('id', $serviceOrderIds ?: [0])
            ->get()
            ->keyBy('id');

        // Mapa de liquidaciones no canceladas por charge.
        $settlementItems = SettlementItem::where('reference_type', 'charge')
            ->whereIn('reference_id', $charges->pluck('id')->all())
            ->whereHas('settlement', fn ($qq) => $qq->where('status', '!=', Settlement::STATUS_CANCELLED))
            ->with('settlement:id,status,payout_status,payout_reference,payout_id,payout_at,notes')
            ->get()
            ->groupBy('reference_id');

        $rows = [];

        foreach ($charges as $charge) {
            $isHogar = $charge->order_type === 'service_order';
            $sector = $isHogar ? 'hogar' : 'comercio';
            if ($sectorFilter !== 'all' && $sectorFilter !== $sector) {
                continue;
            }

            $order = $isHogar ? null : $orders->get((int) $charge->order_id);
            $so = $isHogar ? $serviceOrders->get((int) $charge->order_id) : null;

            // Solo pedidos finalizados.
            if (! $isHogar) {
                if (! $order || (string) $order->status !== 'delivered') {
                    continue;
                }
            } else {
                if (! $so || (string) $so->status !== ServiceOrder::STATUS_COMPLETED) {
                    continue;
                }
            }

            $provider = $isHogar ? $so?->merchant : $order?->provider;
            $providerId = (int) ($provider?->id ?? 0);
            $userId = (int) ($provider?->user_id ?? 0);
            if ($providerId <= 0 || $userId <= 0) {
                continue;
            }

            $providerName = (string) ($provider?->business_name ?: ('Prestador #'.$providerId));
            $clientName = $isHogar
                ? (string) ($so?->customer?->name ?: $so?->customer?->email ?: 'Cliente')
                : (string) ($order?->user?->name ?: $order?->user?->email ?: 'Cliente');
            $label = $isHogar
                ? ('Trabajo #'.($so?->id ?? $charge->order_id))
                : ('Pedido '.($order?->order_number ?: '#'.$charge->order_id));

            $settledItem = ($settlementItems->get($charge->id) ?? collect())->first();
            $settlement = $settledItem?->settlement;
            $settlementStatus = $this->normalizeSettlementStatus($settlement);

            // Filtro por estado.
            if (! $this->matchesStatusFilter($statusFilter, $settlementStatus)) {
                continue;
            }

            // Búsqueda.
            if ($q !== '') {
                $hay = mb_strtolower($providerName.' '.$label.' '.$clientName.' '.($charge->transaction_reference ?? '').' #'.$charge->order_id);
                if (! str_contains($hay, $q)) {
                    continue;
                }
            }

            $gross = (float) $charge->amount;
            $commissionBase = $isHogar ? (float) ($so?->total_amount ?? $gross) : $gross;
            if ($commissionBase <= 0) {
                $commissionBase = $gross;
            }
            $quote = FeeCalculator::quote($charge->module ?: ($isHogar ? 'hogar' : 'mercado'), $commissionBase, 'AR', $charge->currency ?: 'ARS');
            // Comisión variable (% + fijo, SIN mínimo individual): el mínimo se
            // aplica una sola vez por liquidación y luego se reparte.
            $varFee = round($commissionBase * ((float) $quote['percent'] / 100) + (float) $quote['fixed_fee'], 2);
            $varFee = round(max(0, $varFee), 2);

            $key = $providerId.'|'.$sector;
            if (! isset($rows[$key])) {
                $account = $this->resolvePayoutAccount($userId, (string) ($charge->currency ?: 'ARS'));
                $rows[$key] = [
                    'key' => $key,
                    'provider_id' => $providerId,
                    'user_id' => $userId,
                    'provider_name' => $providerName,
                    'provider_avatar' => $provider?->banner_image ? (string) $provider->banner_image : null,
                    'sector' => $sector,
                    'sector_label' => $isHogar ? 'Hogar - Trabajos Finalizados' : 'Comercio - Pedidos Finalizados',
                    'currency' => (string) ($charge->currency ?: 'ARS'),
                    'gross' => 0.0,
                    'fee' => 0.0,
                    'net' => 0.0,
                    'tx_count' => 0,
                    'items_label' => '',
                    'cbu' => $account?->cbu ?: ($account?->iban ?: ''),
                    'alias' => $account?->alias_cbu ?: '',
                    'holder' => $account?->holder_name ?: '',
                    'bank' => $account?->bank ?: '',
                    'has_payout_account' => (bool) $account,
                    'status' => $settlementStatus,
                    'status_label' => $this->statusLabel($settlementStatus, $settlement),
                    'settlement_id' => $settlement?->id,
                    'payout_id' => $settlement?->payout_id,
                    'payout_status' => $settlement?->payout_status,
                    'payout_detail' => $settlement && $settlementStatus !== 'paid'
                        ? ($this->extractPayoutDetail($settlement->notes)
                            ?? ($settlement->payout_status === 'rejected' && empty($settlement->payout_id)
                                ? 'Motivo no registrado (rechazo anterior al control de detalle). Tocá "Reintentar vía MP" para ver qué rechaza MP.'
                                : null))
                        : null,
                    'can_retry_mp' => false,
                    'items' => [],
                ];
            }

            // Si una fila agrupa mixto (no debería por key), mantener el estado más "pendiente".
            $rows[$key]['gross'] = round($rows[$key]['gross'] + $gross, 2);
            $rows[$key]['tx_count']++;
            $rows[$key]['items'][] = [
                'charge_id' => (int) $charge->id,
                'mp_id' => (string) ($charge->transaction_reference ?? ''),
                'date' => $charge->created_at ? Carbon::parse($charge->created_at)->format('Y-m-d H:i') : '',
                'client' => $clientName,
                'label' => $label,
                'gross' => $gross,
                'fee' => 0.0,
                'net' => $gross,
                'commission_base' => $commissionBase,
                'var_fee' => $varFee,
                'min_fee' => (float) $quote['min_fee'],
            ];
        }

        foreach ($rows as &$row) {
            $n = (int) $row['tx_count'];
            $row['items_label'] = $row['sector'] === 'hogar'
                ? ($n === 1 ? '1 Trabajo Finalizado' : $n.' Trabajos Finalizados')
                : ($n === 1 ? '1 Pedido Con Éxito' : $n.' Pedidos Con Éxito');
            $row = $this->applyGroupFeeAndProrate($row);
            $row['can_retry_mp'] = $this->isRetryableRow($row);
        }
        unset($row);

        return collect(array_values($rows))->sortBy([
            ['status', 'asc'],
            ['provider_name', 'asc'],
        ])->values();
    }

    /**
     * Calcula la comisión de la liquidación completa (una fila = un prestador
     * y sector) aplicando el mínimo de la regla UNA sola vez por liquidación
     * —solo cuando el total recaudado supera ese mínimo para que siempre quede
     * neto a transferir— y repartiéndolo proporcionalmente al bruto de cada
     * operación (sin perder centavos en el redondeo).
     */
    private function applyGroupFeeAndProrate(array $row): array
    {
        $items = $row['items'];
        $n = count($items);
        if ($n === 0) {
            return $row;
        }

        $grossCents = array_map(fn ($it) => max(0, (int) round(((float) $it['gross']) * 100)), $items);
        $sumGrossCents = array_sum($grossCents);
        $grossTotal = $sumGrossCents / 100;
        $varFeeSum = round(array_sum(array_map(fn ($it) => (float) ($it['var_fee'] ?? 0), $items)), 2);
        $minFee = 0.0;
        foreach ($items as $it) {
            $minFee = max($minFee, (float) ($it['min_fee'] ?? 0));
        }

        $groupFee = $varFeeSum;
        if ($minFee > 0 && $grossTotal > $minFee) {
            $groupFee = max($groupFee, $minFee);
        }
        $groupFee = round(min($groupFee, max($grossTotal, 0)), 2);
        $groupFee = round(max($groupFee, 0), 2);

        $totalFeeCents = (int) round($groupFee * 100);
        $feeCents = array_fill(0, $n, 0);

        if ($totalFeeCents > 0 && $sumGrossCents > 0) {
            $fractions = [];
            $assigned = 0;
            foreach ($grossCents as $i => $gc) {
                $exact = $totalFeeCents * $gc / $sumGrossCents;
                $floor = (int) floor($exact + 1e-9);
                $feeCents[$i] = $floor;
                $assigned += $floor;
                $fractions[$i] = $exact - $floor;
            }

            $remaining = $totalFeeCents - $assigned;
            if ($remaining > 0) {
                arsort($fractions, SORT_NUMERIC);
                $keys = array_keys($fractions);
                for ($k = 0; $k < $remaining; $k++) {
                    $feeCents[$keys[$k % $n]]++;
                }
            }
        }

        foreach ($items as $i => &$it) {
            $it['fee'] = round($feeCents[$i] / 100, 2);
            $it['net'] = round(max(0, (float) $it['gross'] - $it['fee']), 2);
            unset($it['var_fee'], $it['min_fee']);
        }
        unset($it);

        $row['items'] = $items;
        $row['gross'] = round($grossTotal, 2);
        $row['fee'] = round($totalFeeCents / 100, 2);
        $row['net'] = round(max(0, $row['gross'] - $row['fee']), 2);

        return $row;
    }

    private function normalizeSettlementStatus(?Settlement $settlement): string
    {
        if (! $settlement) {
            return 'pending_payment'; // Pendiente de transferencia / pago
        }

        return match ((string) $settlement->status) {
            Settlement::STATUS_PAID => 'paid',
            Settlement::STATUS_PROCESSING => 'processing',
            Settlement::STATUS_PENDING => 'pending',
            default => 'pending',
        };
    }

    private function statusLabel(string $status, ?Settlement $settlement = null): string
    {
        if ($status === 'processing') {
            $payoutStatus = (string) ($settlement?->payout_status ?? '');
            if ($payoutStatus === 'rejected') {
                return 'Rechazada por MP';
            }
            if ($payoutStatus === 'timeout') {
                return 'Sin respuesta de MP';
            }
            if ($settlement?->payout_id) {
                return in_array($payoutStatus, ['created', 'pending', 'processing', 'in_process'], true)
                    ? 'En proceso (esperando MP)'
                    : 'En Proceso ('.($payoutStatus ?: 'MP').')';
            }

            return 'Pendiente de pago manual';
        }

        return match ($status) {
            'paid' => 'Liquidado',
            'pending' => 'Pendiente',
            'pending_payment' => 'Pendiente de Transferencia',
            default => 'Pendiente',
        };
    }

    private function matchesStatusFilter(string $filter, string $status): bool
    {
        return match ($filter) {
            'pending' => $status === 'pending_payment',
            'processing' => in_array($status, ['pending', 'processing'], true),
            'paid' => $status === 'paid',
            default => true,
        };
    }

    private function periodRange(string $period): array
    {
        $now = now();

        return match ($period) {
            '7' => [$now->copy()->subDays(7)->startOfDay(), null],
            '30' => [$now->copy()->subDays(30)->startOfDay(), null],
            '90' => [$now->copy()->subDays(90)->startOfDay(), null],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'all' => [null, null],
            default => [$now->copy()->subDays(30)->startOfDay(), null],
        };
    }
}
