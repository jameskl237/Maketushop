<?php

namespace App\Support;

use App\Models\Order;

/** Résumé d'une commande pour l'espace client (liste, tableau de bord, suivi). */
final class OrderPresenter
{
    public static function clientSummary(Order $order): array
    {
        $first = $order->products->first();

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'shop_name' => $order->shop?->name,
            'shop_logo' => $order->shop?->logo_url,
            'cover' => $first ? self::productImage($first) : null,
            'first_item' => $first?->name,
            'fulfillment' => $order->fulfillment,
            'payment_mode' => $order->payment_mode,
            'subtotal' => (int) $order->subtotal,
            'delivery_fee' => (int) $order->delivery_fee,
            'service_fee' => (int) $order->service_fee,
            'amount_online' => (int) $order->amount_online,
            'cash_due' => (int) $order->cash_due,
            'total_price' => (float) $order->total_price,
            'refundable_amount' => $order->refundableAmount(),
            'total_products' => $order->total_products,
            'is_paid' => $order->isPaid(),
            'paid_at' => $order->paid_at,
            'created_at' => $order->created_at,
            'vendor_notified_at' => $order->vendor_notified_at,
            'has_delivery_proof' => $order->hasDeliveryProof(),
            'delivery_proof_at' => $order->delivery_proof_at,
            'confirmed_at' => $order->client_confirmed_at,
            'auto_confirmed' => (bool) $order->auto_confirmed_at,
            'auto_confirm_at' => $order->autoConfirmAt(),
            'can_confirm' => $order->canBeConfirmedByClient() && !$order->hasPendingRefund(),
            'can_request_refund' => $order->canRequestRefund(),
            'refund_available_at' => $order->refundAvailableAt(),
            'refund_status' => $order->refundRequest?->status,
            'cancelled_at' => $order->cancelled_at,
        ];
    }

    public static function productImage($product): ?string
    {
        return $product->medias?->where('type', 'image')->sortByDesc('is_principal')->first()?->full_url;
    }
}
