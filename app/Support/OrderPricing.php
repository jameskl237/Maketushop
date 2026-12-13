<?php

namespace App\Support;

/**
 * Calcul des montants d'une commande. Source unique pour l'affichage du
 * checkout, la création de la commande et les remboursements.
 *
 *   livraison + paiement en ligne :  (articles + livraison) + 4 %
 *   retrait  + paiement en ligne :   articles + 4 %
 *   paiement à la livraison :        livraison + 4 % en ligne, articles en espèces
 *
 * Les frais de service restent à la plateforme ; le reste revient au vendeur.
 */
final class OrderPricing
{
    public const FULFILLMENT_DELIVERY = 'delivery';
    public const FULFILLMENT_PICKUP = 'pickup';

    public const MODE_ONLINE = 'online';
    public const MODE_COD = 'cod';

    public static function feePercent(): float
    {
        return (float) config('payments.service_fee_percent', 4);
    }

    public static function serviceFee(int $base): int
    {
        return (int) round($base * self::feePercent() / 100);
    }

    /**
     * @return array{subtotal:int, delivery_fee:int, service_fee:int, amount_online:int, cash_due:int, vendor_amount:int, total:int}
     */
    public static function compute(int $subtotal, int $shopDeliveryFee, string $fulfillment, string $paymentMode): array
    {
        $deliveryFee = $fulfillment === self::FULFILLMENT_DELIVERY ? max(0, $shopDeliveryFee) : 0;

        // Le paiement à la livraison n'a de sens qu'avec une livraison.
        $cod = $paymentMode === self::MODE_COD && $fulfillment === self::FULFILLMENT_DELIVERY;

        $onlineBase = $cod ? $deliveryFee : $subtotal + $deliveryFee;
        $serviceFee = self::serviceFee($onlineBase);

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'service_fee' => $serviceFee,
            'amount_online' => $onlineBase + $serviceFee,
            'cash_due' => $cod ? $subtotal : 0,
            // Part du vendeur passée en séquestre : tout le paiement en ligne, sauf les frais.
            'vendor_amount' => $onlineBase,
            'total' => $subtotal + $deliveryFee,
        ];
    }
}
