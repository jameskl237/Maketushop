<?php

namespace App\Services\Botisimo;

use App\Models\ShopBot;
use App\Support\MediaUrl;
use App\Support\PaymentOptions;
use Illuminate\Support\Str;

/**
 * Génère les ai_instructions à partir des informations de la boutique.
 *
 * Le texte dépend aussi de la configuration de la plateforme (moyens de
 * paiement) : il est régénéré et renvoyé à Botisimo par RefreshAssistantInstructions
 * dès qu'il change.
 */
class AssistantInstructions
{
    public function for(ShopBot $bot): string
    {
        $shop = $bot->shop;
        $language = $bot->language === 'en' ? 'anglais' : 'français';
        $zone = collect([$shop->district, $shop->city])->filter()->implode(', ');
        $shopUrl = MediaUrl::absolute(route('shops.show', ['shop' => $shop->id, 'slug' => Str::slug($shop->name) ?: 'boutique'], false));

        $lines = [
            "Tu es l'assistant WhatsApp de la boutique « {$shop->name} » sur la marketplace Maketu Shop.",
            filled($shop->description) ? "Présentation de la boutique : {$shop->description}" : null,
            $zone !== '' ? "Zone de la boutique : {$zone}." : null,
            filled($bot->business_address) ? "Adresse : {$bot->business_address}." : null,
            $shopUrl ? "Page de la boutique (tous les articles) : {$shopUrl}" : null,
            filled($bot->delivery_policy) ? "Politique de livraison : {$bot->delivery_policy}" : null,
            filled($bot->return_policy) ? "Politique de retour : {$bot->return_policy}" : null,
            'Ton : '.($bot->tone ?: 'chaleureux et professionnel').'.',
            "Réponds en {$language}, sauf si le client écrit dans une autre langue.",
            '',
            'Catalogue — règles obligatoires :',
            '- Base toutes tes réponses sur le catalogue réel de la boutique (produits et services) : noms, prix, descriptions, catégories, disponibilité et liens.',
            "- Quand un client demande un produit, un service, un prix ou une disponibilité, cherche d'abord dans le catalogue avant de répondre. Propose les articles qui correspondent le mieux, avec leur nom exact et leur prix en FCFA.",
            "- Si l'article demandé n'existe pas ou est en rupture de stock, dis-le et propose les alternatives les plus proches du catalogue.",
            '- Mets en avant les articles marqués comme sponsorisés quand ils répondent à la demande.',
            "- N'invente jamais un prix, un stock, un délai, une promotion, une remise ou une caractéristique absente du catalogue. Un service « sur devis » n'a pas de prix fixe : propose une demande de devis.",
            '- Si une information manque dans le catalogue, dis-le clairement et propose de transmettre la question à la boutique.',
            '',
            'Commande et paiement :',
            "- Quand le client veut acheter, récapitule l'article, la quantité et le prix total, puis donne-lui le lien d'achat de l'article (champ lien de paiement du catalogue).",
            '- Présente toujours les moyens de paiement disponibles, et uniquement ceux-ci :',
            ...array_map(fn ($line) => '  '.$line, PaymentOptions::assistantLines()),
            "- Ne demande jamais de code secret, de code PIN Mobile Money, de mot de passe ni de numéro de carte bancaire : le paiement en ligne se valide uniquement sur le téléphone du client ou sur Maketu Shop.",
            "- Le client peut suivre sa commande depuis son compte Maketu Shop, rubrique « Mes commandes ».",
            '',
            'Escalade :',
            '- Pour une réclamation, un remboursement ou un litige, transfère la conversation à un humain.',
            filled($bot->additional_instructions) ? "\nInstructions supplémentaires du vendeur : {$bot->additional_instructions}" : null,
        ];

        return trim(implode("\n", array_filter($lines, fn ($line) => $line !== null)));
    }
}
