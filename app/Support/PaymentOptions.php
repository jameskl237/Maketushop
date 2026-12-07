<?php

namespace App\Support;

use App\Services\CinetPay\CinetPayService;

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
     * Paiement en ligne utilisable de bout en bout : CinetPay exige la clé ET le
     * mot de passe API (cf. CheckoutController).
     */
    public static function onlineAvailable(): bool
    {
        return app(CinetPayService::class)->isConfigured();
    }

    /**
     * Cartes affichées sur la page de choix du mode de paiement.
     * Le paiement en ligne passe par un PUSH Mobile Money CinetPay sur un
     * numéro mobile camerounais : Orange Money et MTN Mobile Money.
     */
    public static function checkoutMethods(): array
    {
        $methods = [
            [
                'key' => 'online',
                'name' => 'Paiement en ligne',
                'channel' => 'cinetpay',
                'description' => 'Mobile Money : Orange Money, MTN Mobile Money (demande de validation envoyée sur votre téléphone)',
                'image' => '/images/payments/cinetpay.svg',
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
        // (HandleInertiaRequests) : la clé suffit à proposer le moyen, le
        // checkout explique l'erreur si le mot de passe API manque.
        if (blank(config('services.cinetpay.api_key'))) {
            $methods = array_values(array_filter($methods, fn ($m) => $m['channel'] !== 'cinetpay'));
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
            $lines[] = '- Paiement en ligne sécurisé sur Maketu Shop par Mobile Money (Orange Money ou MTN Mobile Money) : le client clique sur le lien d\'achat de l\'article, choisit « Acheter sur la plateforme », remplit ses coordonnées de livraison puis valide la demande de paiement reçue sur son téléphone.';
            $lines[] = '- Paiement à la livraison (espèces) : également sur le lien d\'achat de l\'article, via « Acheter sur la plateforme » puis « Paiement à la livraison ».';
        }

        $lines[] = '- Commande directement dans cette conversation WhatsApp : recueille l\'article, la quantité, le nom du client et son adresse de livraison, récapitule la commande avec le total, puis transfère la conversation à un conseiller de la boutique qui confirme la commande et convient du paiement (Mobile Money ou espèces à la livraison).';

        return $lines;
    }
}
