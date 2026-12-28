<?php

namespace App\Console\Commands;

use App\Services\PayoutSettlementService;
use Illuminate\Console\Command;

/**
 * Sincroniza con Mercado Pago las liquidaciones "En proceso" que ya tienen
 * payout_id y las marca como Liquidado cuando MP confirma la acreditación.
 *
 * Pensado para tarea programada en Plesk (por ejemplo cada 15 o 60 minutos):
 *   php artisan payouts:sync
 */
class SyncPayoutsCommand extends Command
{
    protected $signature = 'payouts:sync
        {--limit=50 : Máximo de liquidaciones a revisar por corrida}
        {--dry-run : Solo informa las pendientes, sin consultar MP ni modificar datos}';

    protected $description = 'Sincroniza con Mercado Pago las liquidaciones en proceso para confirmar su acreditación';

    public function handle(PayoutSettlementService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));

        if (! $dryRun && ! (string) config('services.mercadopago.access_token')) {
            $this->warn('Mercado Pago no tiene access_token configurado; no hay payouts para consultar.');

            return self::SUCCESS;
        }

        try {
            $result = $service->syncPendingPayouts($limit, $dryRun);
        } catch (\Throwable $e) {
            $this->error('Error ejecutando payouts:sync: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info(sprintf('Modo simulación: %d liquidación(es) en proceso con payout MP.', $result['checked']));
            foreach ($result['rows'] as $row) {
                $this->line(sprintf('  #%d · payout %s · estado %s · neto $%s', $row['id'], $row['payout_id'], $row['payout_status'], number_format((float) $row['net'], 2, '.', '')));
            }

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Payouts revisados: %d | Liquidados: %d | Siguen en proceso: %d | Rechazados por MP: %d | Errores de consulta: %d',
            $result['checked'],
            $result['paid'],
            $result['processing'],
            $result['rejected'],
            $result['errors']
        ));

        foreach ($result['rows'] as $row) {
            if ($row['result'] !== 'processing') {
                $this->line(sprintf('  #%d (%s): %s', $row['id'], $row['result'], $row['message'] ?? ''));
            }
        }

        // Devuelve SUCCESS en corridas normales (aunque MP siga procesando o haya
        // fallos transitorios ya logueados en storage/logs/payouts.log), para que
        // la tarea de Plesk solo avise por errores reales de ejecución.
        return self::SUCCESS;
    }
}
