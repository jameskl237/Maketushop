<?php

namespace App\Notifications;

use App\Models\RefundRequest;

/** Décision de l'administration sur une demande de remboursement (client ou vendeur). */
class RefundDecidedNotification extends BaseSiteNotification
{
    public function __construct(
        private RefundRequest $refund,
        private bool $forVendor = false
    ) {}

    protected function payload(): array
    {
        $order = $this->refund->order;
        $accepted = $this->refund->status === RefundRequest::STATUS_REFUNDED;
        $amount = number_format($this->refund->amount, 0, ',', ' ') . ' FCFA';

        if ($this->forVendor) {
            $title = $accepted ? 'Commande remboursée au client' : 'Remboursement refusé';
            $message = $accepted
                ? sprintf('La commande %s a été annulée et remboursée au client. La somme en attente a été retirée de votre solde.', $order?->order_number)
                : sprintf('La demande de remboursement de la commande %s a été refusée. La commande suit son cours.', $order?->order_number);
            $url = $order ? route('backoffice.supplier.orders.show', $order->id) : null;
        } else {
            $title = $accepted ? 'Remboursement effectué' : 'Remboursement refusé';
            $message = $accepted
                ? sprintf('Vous avez été remboursé de %s pour la commande %s (les frais de service restent acquis).', $amount, $order?->order_number)
                : sprintf('Votre demande de remboursement pour la commande %s a été refusée%s', $order?->order_number,
                    filled($this->refund->admin_notes) ? ' : ' . $this->refund->admin_notes . '.' : '.');
            $url = $order ? route('orders.track', $order->id) : null;
        }

        return [
            'type' => $accepted ? 'refund.refunded' : 'refund.rejected',
            'title' => $title,
            'message' => $message,
            'url' => $url,
            'order_id' => $order?->id,
            'order_number' => $order?->order_number,
            'icon' => $accepted ? 'refund' : 'cancel',
        ];
    }
}
