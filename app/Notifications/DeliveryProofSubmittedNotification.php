<?php

namespace App\Notifications;

use App\Models\Order;

/** Le vendeur a déposé sa photo de livraison : le client doit confirmer la réception. */
class DeliveryProofSubmittedNotification extends BaseSiteNotification
{
    public function __construct(private Order $order) {}

    protected function payload(): array
    {
        return [
            'type' => 'order.proof_submitted',
            'title' => 'Confirmez la réception de votre commande',
            'message' => sprintf(
                'La boutique indique avoir %s la commande %s. Confirmez la réception si tout est en ordre (sans réponse, elle sera clôturée dans %d jours).',
                $this->order->isPickup() ? 'remis' : 'livré',
                $this->order->order_number,
                (int) config('payments.auto_confirm_after_days', 7)
            ),
            'url' => route('orders.track', $this->order->id),
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'icon' => 'receipt',
        ];
    }
}
