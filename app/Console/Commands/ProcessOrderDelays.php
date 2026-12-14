<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Notifications\RefundAvailableNotification;
use App\Services\Order\OrderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Échéances des commandes payées :
 *
 *   paiement + 7 j sans réception confirmée ... le client est prévenu qu'il peut
 *                                              demander un remboursement
 *   photo de livraison + 7 j, sans réponse .... la commande est clôturée d'office
 *                                              et le vendeur payé
 */
class ProcessOrderDelays extends Command
{
    protected $signature = 'orders:process-delays {--dry-run : Affiche les commandes concernées sans rien modifier}';

    protected $description = 'Prévient le client quand le remboursement devient possible et clôture les commandes livrées restées sans réponse';

    public function __construct(private OrderService $orders)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $noticed = $this->noticeRefundAvailable($dryRun);
        $confirmed = $this->autoConfirm($dryRun);

        $this->newLine();
        $this->info(sprintf(
            '%s%d client(s) prévenu(s), %d commande(s) clôturée(s) d\'office.',
            $dryRun ? '[simulation] ' : '',
            $noticed,
            $confirmed
        ));

        return self::SUCCESS;
    }

    private function noticeRefundAvailable(bool $dryRun): int
    {
        $orders = Order::awaitingDelivery()
            ->whereNull('refund_notice_at')
            ->whereDoesntHave('refundRequest')
            ->where('paid_at', '<=', now()->subDays((int) config('payments.refund_after_days', 7)))
            ->with('user')
            ->get()
            ->filter(fn (Order $order) => $order->refundableAmount() > 0);

        foreach ($orders as $order) {
            $this->line("  remboursement possible → {$order->order_number}");

            if ($dryRun) {
                continue;
            }

            $order->update(['refund_notice_at' => now()]);
            $order->user?->notify(new RefundAvailableNotification($order));
        }

        return $orders->count();
    }

    private function autoConfirm(bool $dryRun): int
    {
        $orders = Order::awaitingDelivery()
            ->whereNotNull('delivery_proof_at')
            ->where('delivery_proof_at', '<=', now()->subDays((int) config('payments.auto_confirm_after_days', 7)))
            ->whereDoesntHave('refundRequest', fn ($q) => $q->where('status', 'pending'))
            ->get();

        $count = 0;

        foreach ($orders as $order) {
            $this->line("  clôture d'office → {$order->order_number}");

            if ($dryRun) {
                $count++;
                continue;
            }

            try {
                if ($this->orders->autoConfirm($order)) {
                    $count++;
                }
            } catch (\Throwable $e) {
                Log::error('Orders.auto_confirm_failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                $this->error("  échec pour {$order->order_number} : {$e->getMessage()}");
            }
        }

        return $count;
    }
}
