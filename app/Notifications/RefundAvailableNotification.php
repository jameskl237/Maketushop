<?php

namespace App\Notifications;

use App\Models\Order;

/** Délai écoulé sans réception confirmée : le client peut demander un remboursement. */
class RefundAvailableNotification extends BaseSiteNotification
{
    public function __construct(private Order $order) {}

    protected function payload(): array
    {
        return [
            'type' => 'order.refund_available',
            'title' => 'Commande toujours pas reçue ?',
            'message' => sprintf(
                'Vous n\'avez pas confirmé la réception de la commande %s. Si vous ne l\'avez pas reçue, vous pouvez demander le remboursement de %s FCFA.',
                $this->order->order_number,
                number_format($this->order->refundableAmount(), 0, ',', ' ')
            ),
            'url' => route('orders.track', $this->order->id),
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'icon' => 'warning',
        ];
    }
}
