<?php

namespace App\Support;

use App\Services\Payment\PaymentManager;

/**
 * Moyens de paiement réellement proposés aux acheteurs.
 *
 * Source unique pour la page de paiement (checkout) et pour les instructions
 * de l'assistant IA WhatsApp : l'assistant n'annonce que ce que le site sait
 * vraiment encaisser.
 */
class PaymentOptions
{
    /**
     * Paiement en ligne utilisable de bout en bout (Fapshi : API User + API Key).
     */
    public static function onlineAvailable(): bool
    {
        return app(PaymentManager::class)->isOnlineConfigured();
    }

    /**
     * Cartes affichées sur la page de choix du mode de paiement.
     * Le paiement en ligne passe par la page de paiement Fapshi :
     * MTN Mobile Money et Orange Money.
     */
    public static function checkoutMethods(): array
    {
        $manager = app(PaymentManager::class);

        $methods = [
            [
                'key' => 'online',
                'name' => 'Paiement en ligne',
                'channel' => $manager->provider(),
                'description' => 'Mobile Money : MTN Mobile Money, Orange Money (vous saisissez votre numéro sur la page de paiement sécurisée)',
                'image' => '/images/payments/mobile-money.svg',
            ],
            [
                'key' => 'cod',
                'name' => 'Paiement à la livraison',
                'channel' => 'cod',
                'description' => 'Vous payez en espèces à la réception de votre commande',
                'image' => '/images/payments/cash-delivery.svg',
            ],
        ];

        // Même règle que l'affichage du bouton « Payer sur la plateforme »
        // (HandleInertiaRequests).
        if (!$manager->isOnlineAdvertised()) {
            $methods = array_values(array_filter($methods, fn ($m) => $m['key'] !== 'online'));
        }

        return $methods;
    }

    /**
     * Lignes destinées aux instructions de l'assistant IA.
     *
     * @return array<int, string>
     */
    public static function assistantLines(): array
    {
        $lines = [];

        if (self::onlineAvailable()) {
            $lines[] = '- Paiement en ligne sécurisé sur Maketu Shop par Mobile Money (Orange Money ou MTN Mobile Money) : le client clique sur le lien d\'achat de l\'article, choisit « Acheter sur la plateforme », remplit ses coordonnées de livraison puis règle par Mobile Money (validation sur son téléphone).';
            $lines[] = '- Paiement à la livraison (espèces) : également sur le lien d\'achat de l\'article, via « Acheter sur la plateforme » puis « Paiement à la livraison ».';
        }

        $lines[] = '- Commande directement dans cette conversation WhatsApp : recueille l\'article, la quantité, le nom du client et son adresse de livraison, récapitule la commande avec le total, puis transfère la conversation à un conseiller de la boutique qui confirme la commande et convient du paiement (Mobile Money ou espèces à la livraison).';

        return $lines;
    }
}
