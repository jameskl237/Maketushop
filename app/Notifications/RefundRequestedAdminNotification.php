<?php

namespace App\Notifications;

use App\Models\RefundRequest;

/** Une demande de remboursement attend la décision de l'administration. */
class RefundRequestedAdminNotification extends BaseSiteNotification
{
    public function __construct(private RefundRequest $refund) {}

    protected function payload(): array
    {
        return [
            'type' => 'refund.requested',
            'title' => 'Demande de remboursement à examiner',
            'message' => sprintf(
                'Commande %s : %s demande le remboursement de %s FCFA.',
                $this->refund->order?->order_number ?? '—',
                $this->refund->user?->name ?? 'un client',
                number_format($this->refund->amount, 0, ',', ' ')
            ),
            'url' => route('backoffice.admin.refunds.index'),
            'refund_id' => $this->refund->id,
            'icon' => 'refund',
        ];
    }
}
