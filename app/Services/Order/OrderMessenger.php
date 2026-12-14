<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\URL;

/**
 * Messages WhatsApp préparés par la plateforme.
 *
 * WhatsApp n'autorise pas l'envoi automatique depuis le numéro du client : on
 * prépare un lien wa.me prérempli que le client envoie d'un geste. Le lien
 * « Voir la commande » placé en tête du message affiche la mascotte en aperçu
 * (balises Open Graph de la page de partage) et mène le vendeur à sa commande.
 */
class OrderMessenger
{
    /** Lien vers la commande côté vendeur, avec aperçu (mascotte) pour WhatsApp. */
    public function vendorLink(Order $order): string
    {
        return URL::signedRoute('orders.vendor-link', ['order' => $order->id]);
    }

    public function vendorMessage(Order $order): string
    {
        $order->loadMissing(['products', 'shop']);
        $fcfa = fn (int|float|string|null $v) => number_format((int) round((float) $v), 0, ',', ' ') . ' FCFA';

        $lines = [
            '🛍️ *Nouvelle commande MaketuShop*',
            $this->vendorLink($order),
            '',
            '*Commande :* ' . $order->order_number,
            '*Boutique :* ' . ($order->shop?->name ?? '—'),
            '',
            '*Articles*',
        ];

        foreach ($order->products as $product) {
            $qty = (int) $product->pivot->quantity;
            $price = (float) $product->pivot->price;
            $lines[] = sprintf('• %s × %d — %s', $product->name, $qty, $fcfa($price * $qty));
            $lines[] = '   ' . route('share.product', $product->id);
        }

        $lines[] = '';
        $lines[] = '*Sous-total articles :* ' . $fcfa($order->subtotal);

        if ($order->isPickup()) {
            $lines[] = '*Mode :* 🏬 Retrait en boutique (je passe récupérer la commande)';
        } else {
            $lines[] = '*Livraison :* ' . $fcfa($order->delivery_fee);
            $lines[] = '*Adresse de livraison :* ' . $order->delivery_address;
        }

        $lines[] = '';

        if ($order->isCashOnDelivery()) {
            $lines[] = '💳 *Paiement :* seuls les frais de livraison (' . $fcfa($order->delivery_fee) . ') ont été payés sur MaketuShop.';
            $lines[] = '💵 *À encaisser en main propre à la livraison :* ' . $fcfa($order->cash_due);
        } else {
            $lines[] = '✅ *Paiement :* ' . $fcfa($order->refundableAmount()) . ' payés sur MaketuShop'
                . ($order->isPickup() ? ' (articles).' : ' (articles + livraison).');
            $lines[] = 'Rien à encaisser auprès du client.';
        }

        $lines[] = '';
        $lines[] = '*Client :* ' . trim($order->customer_first_name . ' ' . $order->customer_last_name);
        $lines[] = '*Téléphone :* ' . $order->phone_number;
        $lines[] = '';
        $lines[] = 'Après la ' . ($order->isPickup() ? 'remise' : 'livraison')
            . ', ajoutez la photo dans « Mes commandes » pour être payé.';

        return implode("\n", $lines);
    }

    /** wa.me vers le numéro de la boutique, ou null si la boutique n'en a pas. */
    public function vendorWhatsappUrl(Order $order): ?string
    {
        $order->loadMissing('shop.user');
        $phone = $order->shop?->phone ?: $order->shop?->user?->phone;

        return $this->waUrl($phone, $this->vendorMessage($order));
    }

    /** Message du vendeur au client : merci de confirmer la réception. */
    public function clientConfirmMessage(Order $order): string
    {
        $order->loadMissing('shop');

        return implode("\n", [
            'Bonjour ' . $order->customer_first_name . ',',
            '',
            sprintf(
                'Votre commande %s de %s vous a été %s. Merci de confirmer la réception sur MaketuShop :',
                $order->order_number,
                $order->shop?->name ?? 'notre boutique',
                $order->isPickup() ? 'remise' : 'livrée'
            ),
            route('orders.track', $order->id),
            '',
            'Merci pour votre confiance !',
        ]);
    }

    public function clientWhatsappUrl(Order $order): ?string
    {
        return $this->waUrl($order->phone_number, $this->clientConfirmMessage($order));
    }

    private function waUrl(?string $phone, string $text): ?string
    {
        $digits = ltrim(PhoneNumber::toE164($phone), '+');

        return $digits !== '' ? 'https://wa.me/' . $digits . '?text=' . rawurlencode($text) : null;
    }
}
