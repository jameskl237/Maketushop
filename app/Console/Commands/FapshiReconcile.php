<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payment\PaymentManager;
use Illuminate\Console\Command;

/**
 * Fapshi n'envoie chaque webhook qu'une fois, sans relance : on revérifie
 * régulièrement les paiements encore en attente.
 *   php artisan fapshi:reconcile
 */
class FapshiReconcile extends Command
{
    protected $signature = 'fapshi:reconcile {--hours=48 : Ancienneté maximale des paiements revérifiés}';

    protected $description = 'Revérifie auprès de Fapshi les paiements encore en attente (webhooks manqués)';

    public function handle(PaymentManager $manager): int
    {
        $payments = Payment::where('provider', Payment::PROVIDER_FAPSHI)
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('provider_reference')
            ->where('created_at', '>=', now()->subHours((int) $this->option('hours')))
            ->where('created_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->limit(200)
            ->get();

        $updated = 0;

        foreach ($payments as $payment) {
            $fresh = $manager->sync($payment);

            if ($fresh->status !== Payment::STATUS_PENDING) {
                $updated++;
                $this->line("{$payment->transaction_id} → {$fresh->status}");
            }
        }

        $this->info("{$payments->count()} paiement(s) vérifié(s), {$updated} mis à jour.");

        return self::SUCCESS;
    }
}
