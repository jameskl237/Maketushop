<?php

namespace App\Services\Refund;

use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\User;
use App\Models\VendorBalance;
use App\Notifications\RefundDecidedNotification;
use App\Notifications\RefundRequestedAdminNotification;
use App\Notifications\RefundRequestedVendorNotification;
use App\Services\Order\OrderService;
use Illuminate\Support\Facades\DB;

/**
 * Remboursements.
 *
 * Sans réception confirmée 7 jours après le paiement, le client peut demander
 * un remboursement. L'administration tranche au vu de la photo de livraison :
 *   - acceptée : la commande est annulée, le séquestre du vendeur repris, et
 *     le client remboursé du montant payé en ligne HORS frais de service
 *     (virement effectué depuis le tableau de bord Fapshi) ;
 *   - refusée : la commande suit son cours.
 */
class RefundService
{
    public const REASON_NOT_RECEIVED = 'commande non reçue';

    public function __construct(private OrderService $orders) {}

    public function request(Order $order, User $client, ?string $reason = null): RefundRequest
    {
        $order->loadMissing(['refundRequest', 'shop', 'payment']);

        if ($order->user_id !== $client->id) {
            throw new \RuntimeException('Cette commande ne vous appartient pas');
        }

        if (!$order->canRequestRefund()) {
            throw new \RuntimeException(match (true) {
                $order->refundRequest !== null => 'Une demande de remboursement existe déjà pour cette commande',
                !$order->isPaid() => 'Cette commande n\'a pas été payée',
                !$order->isInProgress() => 'Cette commande n\'est plus en cours',
                $order->refundableAmount() <= 0 => 'Aucun montant payé en ligne à rembourser pour cette commande',
                default => sprintf(
                    'Vous pourrez demander un remboursement à partir du %s',
                    $order->refundAvailableAt()?->format('d/m/Y à H:i')
                ),
            });
        }

        $refund = RefundRequest::create([
            'order_id' => $order->id,
            'user_id' => $client->id,
            'amount' => $order->refundableAmount(),
            'currency' => config('payments.currency', 'XAF'),
            'status' => RefundRequest::STATUS_PENDING,
            'reason' => filled($reason) ? trim($reason) : self::REASON_NOT_RECEIVED,
            'phone_number' => $order->phone_number,
            'transaction_id' => $order->payment?->transaction_id,
        ]);

        User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPERADMIN])
            ->get()
            ->each
            ->notify(new RefundRequestedAdminNotification($refund->load(['order', 'user'])));

        $order->shop?->user?->notify(new RefundRequestedVendorNotification($order));

        return $refund;
    }

    /** L'admin a effectué le virement : la commande est annulée et le séquestre repris. */
    public function markAsRefunded(RefundRequest $refund, User $admin, ?string $notes = null): void
    {
        DB::transaction(function () use ($refund, $admin, $notes) {
            $refund = RefundRequest::whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if (!$refund->isPending()) {
                throw new \RuntimeException('Cette demande a déjà été traitée');
            }

            $order = $refund->order;

            if ($order && $order->isDelivered()) {
                throw new \RuntimeException('Cette commande est déjà livrée : le vendeur a été payé');
            }

            if ($order && !$order->isCancelled()) {
                $order->update([
                    'status' => Order::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancellation_reason' => $refund->reason,
                    'is_delivered' => false,
                ]);

                $this->reverseVendorEscrow($order);
            }

            $refund->update([
                'status' => RefundRequest::STATUS_REFUNDED,
                'processed_by' => $admin->id,
                'admin_notes' => $notes,
                'refunded_at' => now(),
            ]);
        });

        $this->notifyDecision($refund->fresh(['order.shop.user', 'user']));
    }

    public function reject(RefundRequest $refund, User $admin, ?string $notes = null): void
    {
        if (!$refund->isPending()) {
            throw new \RuntimeException('Cette demande a déjà été traitée');
        }

        $refund->update([
            'status' => RefundRequest::STATUS_REJECTED,
            'processed_by' => $admin->id,
            'admin_notes' => $notes,
            'rejected_at' => now(),
        ]);

        $this->notifyDecision($refund->fresh(['order.shop.user', 'user']));
    }

    /** L'argent n'a jamais été acquis au vendeur : il quitte son séquestre. */
    private function reverseVendorEscrow(Order $order): void
    {
        foreach ($this->orders->vendorSharesFor($order) as $vendorId => $share) {
            if ($share['vendor_amount'] > 0) {
                VendorBalance::initForUser($vendorId)->reversePending(
                    $share['vendor_amount'],
                    "Remboursement - Commande #{$order->order_number}",
                    $order
                );
            }
        }
    }

    private function notifyDecision(RefundRequest $refund): void
    {
        $refund->user?->notify(new RefundDecidedNotification($refund));
        $refund->order?->shop?->user?->notify(new RefundDecidedNotification($refund, forVendor: true));
    }
}
