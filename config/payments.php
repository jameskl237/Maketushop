<?php

return [
    'min_withdrawal' => env('MIN_WITHDRAWAL', 500),
    'currency' => env('PAYMENT_CURRENCY', 'XAF'),
    // Pays des numéros mobiles acceptés (indicatif ajouté aux numéros locaux).
    'country' => env('PAYMENT_COUNTRY', 'CM'),

    // Frais de service ajoutés au montant payé en ligne par le client. Ils
    // restent à la plateforme : le vendeur reçoit le prix (et la livraison).
    'service_fee_percent' => (float) env('PAYMENT_SERVICE_FEE_PERCENT', 4),

    // Sans réception confirmée après ce délai (depuis le paiement), le client
    // peut demander un remboursement ; l'administration tranche.
    'refund_after_days' => (int) env('ORDER_REFUND_AFTER_DAYS', 7),

    // Photo de livraison déposée et ni confirmation ni demande de
    // remboursement après ce délai : la commande est clôturée d'office.
    'auto_confirm_after_days' => (int) env('ORDER_AUTO_CONFIRM_AFTER_DAYS', 7),
];
