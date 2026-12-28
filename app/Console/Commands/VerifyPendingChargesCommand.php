<?php

namespace App\Console\Commands;

use App\Models\Charge;
use App\Services\CheckoutService;
use App\Services\MercadoPagoGateway;
use Illuminate\Console\Command;

/**
 * Red de seguridad para la acreditación instantánea: revisa en Mercado Pago
 * los cobros de MP que siguen pendientes y los acredita si MP ya los aprobó,
 * sin depender de que el webhook haya llegado.
 *
 * Pensado para tarea programada en Plesk (por ejemplo cada 5 minutos):
 *   php artisan charges:verify-pending
 */
class VerifyPendingChargesCommand extends Command
{
    protected $signature = 'charges:verify-pending
        {--limit=50 : Máximo de cobros pendientes a revisar por corrida}
        {--dry-run : Solo informa los pendientes, sin consultar MP ni modificar datos}';

    protected $description = 'Verifica en Mercado Pago los cobros pendientes y acredita los pagos aprobados';

    public function handle(CheckoutService $checkout, MercadoPagoGateway $gateway): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $charges = Charge::where('method', Charge::METHOD_MERCADOPAGO)
            ->where('status', Charge::STATUS_PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($dryRun) {
            $this->info(sprintf('Modo simulación: %d cobro(s) de Mercado Pago pendientes.', $charges->count()));
            foreach ($charges as $charge) {
                $this->line(sprintf(
                    '  #%d · %s #%d · $%s',
                    $charge->id,
                    $charge->order_type,
                    $charge->order_id,
                    number_format((float) $charge->amount, 2, '.', '')
                ));
            }

            return self::SUCCESS;
        }

        if (! $gateway->configured()) {
            $this->warn('Mercado Pago no tiene access_token configurado; no hay cobros para consultar.');

            return self::SUCCESS;
        }

        $verified = 0;
        $stillPending = 0;
        $ignored = 0;
        $errors = 0;

        foreach ($charges as $charge) {
            try {
                $result = $checkout->settleChargeFromMp($charge);
            } catch (\Throwable $e) {
                $errors++;
                $this->error(sprintf('  #%d: error al verificar (%s)', $charge->id, $e->getMessage()));
                continue;
            }

            match ($result) {
                'verified' => $verified++,
                'ignored' => $ignored++,
                default => $stillPending++,
            };
        }

        $this->info(sprintf(
            'Cobros revisados: %d | Acreditados: %d | Siguen pendientes: %d | Omitidos: %d | Errores: %d',
            $charges->count(),
            $verified,
            $stillPending,
            $ignored,
            $errors
        ));

        return self::SUCCESS;
    }
}
