<?php

namespace App\Notifications;

use App\Models\Order;

/** Le client réclame un remboursement : le vendeur est invité à prouver la livraison. */
class RefundRequestedVendorNotification extends BaseSiteNotification
{
    public function __construct(private Order $order) {}

    protected function payload(): array
    {
        return [
            'type' => 'refund.requested_vendor',
            'title' => 'Le client demande un remboursement',
            'message' => sprintf(
                'Le client de la commande %s n\'a pas confirmé la réception et demande un remboursement. %s',
                $this->order->order_number,
                $this->order->hasDeliveryProof()
                    ? 'Votre photo de livraison a été transmise à l\'administration.'
                    : 'Déposez votre photo de livraison au plus vite pour que l\'administration puisse en tenir compte.'
            ),
            'url' => route('backoffice.supplier.orders.show', $this->order->id),
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'icon' => 'warning',
        ];
    }
}
