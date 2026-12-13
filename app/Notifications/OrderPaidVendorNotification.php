<?php

namespace App\Notifications;

use App\Models\Order;

/** Le vendeur est prévenu qu'une commande de sa boutique vient d'être payée. */
class OrderPaidVendorNotification extends BaseSiteNotification
{
    public function __construct(private Order $order) {}

    protected function payload(): array
    {
        $fcfa = fn (int $v) => number_format($v, 0, ',', ' ') . ' FCFA';

        $message = $this->order->isCashOnDelivery()
            ? sprintf(
                'Commande %s : les frais de livraison (%s) ont été payés en ligne. Le client vous réglera %s en main propre à la livraison.',
                $this->order->order_number,
                $fcfa((int) $this->order->delivery_fee),
                $fcfa((int) $this->order->cash_due)
            )
            : sprintf(
                'Commande %s payée en ligne : %s vous reviennent, versés après confirmation de réception par le client.',
                $this->order->order_number,
                $fcfa($this->order->refundableAmount())
            );

        return [
            'type' => 'order.paid',
            'title' => $this->order->isPickup() ? 'Nouvelle commande à retirer en boutique' : 'Nouvelle commande à livrer',
            'message' => $message,
            'url' => route('backoffice.supplier.orders.show', $this->order->id),
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'icon' => 'payment',
        ];
    }
}
