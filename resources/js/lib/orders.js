/** Helpers partagés par les écrans de commande, portefeuille et remboursement. */

export const ORDER_STATUS = {
    pending: { label: 'En attente de paiement', variant: 'secondary' },
    in_progress: { label: 'En cours', variant: 'default' },
    delivered: { label: 'Livrée', variant: 'outline' },
    cancelled: { label: 'Annulée', variant: 'destructive' },
};

export const PAYMENT_STATUS = {
    pending: { label: 'En attente', variant: 'secondary' },
    success: { label: 'Réussi', variant: 'default' },
    failed: { label: 'Échoué', variant: 'destructive' },
};

export const REQUEST_STATUS = {
    pending: { label: 'En attente', variant: 'secondary' },
    approved: { label: 'Approuvée', variant: 'default' },
    paid: { label: 'Versée', variant: 'outline' },
    refunded: { label: 'Remboursée', variant: 'outline' },
    rejected: { label: 'Refusée', variant: 'destructive' },
};

/** Montants en FCFA : entiers, séparateur d'espace insécable. */
export function money(amount) {
    const value = Number(amount ?? 0);
    return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(value) + ' FCFA';
}

export function datetime(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('fr-FR', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}

export function date(value) {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('fr-FR', {
        day: '2-digit', month: '2-digit', year: 'numeric',
    });
}

/** « dans 3 jours », « il y a 2 heures » — pour les échéances d'annulation. */
export function relative(value) {
    if (!value) return '—';
    const diff = new Date(value).getTime() - Date.now();
    const rtf = new Intl.RelativeTimeFormat('fr', { numeric: 'auto' });
    const units = [
        ['day', 86400000],
        ['hour', 3600000],
        ['minute', 60000],
    ];

    for (const [unit, ms] of units) {
        if (Math.abs(diff) >= ms || unit === 'minute') {
            return rtf.format(Math.round(diff / ms), unit);
        }
    }
    return '—';
}

export function statusMeta(map, status) {
    return map[status] ?? { label: status ?? '—', variant: 'secondary' };
}

/**
 * Étape lisible d'une commande côté client, avec la prochaine action attendue.
 * tone : couleur du badge (amber = action du client, primary = en attente, green = terminé).
 */
export function clientStage(order) {
    if (order.status === 'cancelled') return { label: 'Annulée · remboursée', tone: 'red' };
    if (order.status === 'delivered') return { label: order.auto_confirmed ? 'Livrée (clôturée)' : 'Livrée', tone: 'green' };
    if (!order.is_paid) return { label: 'Paiement en attente', tone: 'muted' };
    if (order.refund_status === 'pending') return { label: 'Remboursement à l\'étude', tone: 'amber' };
    if (order.can_confirm) return { label: 'Confirmez la réception', tone: 'amber', action: true };
    if (!order.vendor_notified_at) return { label: 'Prévenez la boutique', tone: 'amber', action: true };
    if (order.can_request_refund) return { label: 'Remboursement possible', tone: 'amber', action: true };
    return { label: order.fulfillment === 'pickup' ? 'À retirer en boutique' : 'En cours de livraison', tone: 'primary' };
}

export const TONE_CLASSES = {
    red: 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300',
    green: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
    amber: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
    primary: 'bg-primary/10 text-primary',
    muted: 'bg-muted text-muted-foreground',
};
