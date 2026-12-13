<?php

namespace App\Notifications;

use App\Models\Order;

/** Commande livrée (confirmée par le client ou clôturée d'office) : le séquestre est libéré. */
class OrderConfirmedVendorNotification extends BaseSiteNotification
{
    public function __construct(
        private Order $order,
        private int $releasedAmount,
        private bool $automatic = false
    ) {}

    protected function payload(): array
    {
        return [
            'type' => 'order.confirmed',
            'title' => $this->automatic ? 'Commande clôturée automatiquement' : 'Livraison confirmée par le client',
            'message' => sprintf(
                '%s %s FCFA ont été versés sur votre solde disponible.',
                $this->automatic
                    ? sprintf('La commande %s a été clôturée sans réclamation du client.', $this->order->order_number)
                    : sprintf('Le client a confirmé la réception de la commande %s.', $this->order->order_number),
                number_format($this->releasedAmount, 0, ',', ' ')
            ),
            'url' => route('backoffice.supplier.wallet.index'),
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'icon' => 'success',
        ];
    }
}
