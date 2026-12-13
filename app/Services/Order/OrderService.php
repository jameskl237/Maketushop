<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\VendorBalance;
use App\Notifications\DeliveryProofSubmittedNotification;
use App\Notifications\OrderConfirmedVendorNotification;
use App\Notifications\OrderPaidClientNotification;
use App\Notifications\OrderPaidVendorNotification;
use App\Services\Receipt\ReceiptService;
use App\Support\OrderPricing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cycle de vie d'une commande (une boutique par commande) :
 *
 *   pending ──paiement──> in_progress ──photo du vendeur + confirmation client──> delivered
 *                              │                 (ou clôture d'office 7 j après la photo)
 *                              └──demande de remboursement acceptée par l'admin──> cancelled
 *
 * Le montant payé en ligne, hors frais de service, part en séquestre chez le
 * vendeur et n'est disponible qu'une fois la commande livrée.
 */
class OrderService
{
    public const VENDOR_STATUS_PENDING = 'pending';
    public const VENDOR_STATUS_ACCEPTED = 'accepted';
    public const VENDOR_STATUS_PREPARING = 'preparing';
    public const VENDOR_STATUS_SHIPPED = 'shipped';
    public const VENDOR_STATUS_DELIVERED = 'delivered';

    /** Commission des commandes antérieures au modèle « frais de service client ». */
    private const LEGACY_FEE_PERCENT = 10;

    /**
     * @param  array{first_name:string,last_name:string,phone_number:string,delivery_address?:?string}  $customer
     * @param  array<int, array{product_id:int, quantity:int}>  $items
     */
    public function createOrder(
        int $userId,
        Shop $shop,
        array $customer,
        array $items,
        string $fulfillment = OrderPricing::FULFILLMENT_DELIVERY,
        string $paymentMode = OrderPricing::MODE_ONLINE,
    ): Order {
        return DB::transaction(function () use ($userId, $shop, $customer, $items, $fulfillment, $paymentMode) {
            $products = Product::whereIn('id', collect($items)->pluck('product_id'))->get()->keyBy('id');

            $lines = collect($items)
                ->groupBy('product_id')
                ->map(function ($rows, $productId) use ($products, $shop) {
                    $product = $products->get((int) $productId);

                    if (!$product || (int) $product->shop_id !== $shop->id) {
                        throw new \InvalidArgumentException('Tous les articles doivent provenir de la même boutique.');
                    }

                    return [
                        'product' => $product,
                        'quantity' => max(1, (int) $rows->sum('quantity')),
                        'price' => (int) round((float) $product->price),
                    ];
                })
                ->values();

            if ($lines->isEmpty()) {
                throw new \InvalidArgumentException('La commande est vide.');
            }

            $subtotal = (int) $lines->sum(fn ($line) => $line['price'] * $line['quantity']);
            $pricing = OrderPricing::compute($subtotal, (int) $shop->delivery_fee, $fulfillment, $paymentMode);
            $isCod = $paymentMode === OrderPricing::MODE_COD && $fulfillment === OrderPricing::FULFILLMENT_DELIVERY;

            $order = Order::create([
                'order_number' => $this->generateOrderNumber(),
                'user_id' => $userId,
                'shop_id' => $shop->id,
                'customer_first_name' => $customer['first_name'],
                'customer_last_name' => $customer['last_name'],
                'phone_number' => $customer['phone_number'],
                'delivery_address' => $fulfillment === OrderPricing::FULFILLMENT_DELIVERY
                    ? ($customer['delivery_address'] ?? '')
                    : 'Retrait en boutique',
                'fulfillment' => $fulfillment,
                'payment_mode' => $isCod ? OrderPricing::MODE_COD : OrderPricing::MODE_ONLINE,
                'total_products' => (int) $lines->sum('quantity'),
                'total_price' => $pricing['total'],
                'subtotal' => $pricing['subtotal'],
                'delivery_fee' => $pricing['delivery_fee'],
                'service_fee' => $pricing['service_fee'],
                'amount_online' => $pricing['amount_online'],
                'cash_due' => $pricing['cash_due'],
                'status' => Order::STATUS_PENDING,
                'is_paid' => false,
                'is_delivered' => false,
                'payment_method' => 'fapshi',
                'vendor_status' => self::VENDOR_STATUS_PENDING,
                'platform_fee' => 0,
                'vendor_amount' => 0,
            ]);

            foreach ($lines as $line) {
                $order->products()->attach($line['product']->id, [
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                ]);
            }

            return $order->fresh();
        });
    }

    /**
     * Paiement validé : la commande passe « en cours », la part du vendeur part
     * en séquestre, le reçu est généré et les deux parties sont notifiées.
     *
     * Idempotent : un second webhook ne recrédite pas le séquestre.
     */
    public function markAsPaid(Order $order): void
    {
        $credited = DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            if (!$order || $order->isPaid()) {
                return null;
            }

            $order->update([
                'is_paid' => true,
                'paid_at' => now(),
                'status' => Order::STATUS_IN_PROGRESS,
            ]);

            return $this->creditVendorPendingBalance($order);
        });

        if ($credited === null) {
            return;
        }

        $order = $order->fresh();
        $this->generateReceipt($order);
        $this->notifyPayment($order, $credited);
    }

    /** Le client a ouvert le message WhatsApp prérempli destiné au vendeur. */
    public function markVendorNotified(Order $order): void
    {
        if ($order->isPaid() && !$order->vendor_notified_at) {
            $order->update(['vendor_notified_at' => now()]);
        }
    }

    /**
     * Le vendeur atteste la livraison (ou la remise en boutique) avec une photo.
     * Le séquestre n'est libéré qu'à la confirmation du client.
     */
    public function attachDeliveryProof(Order $order, int $vendorId, UploadedFile $photo): void
    {
        if (!$order->isPaid()) {
            throw new \RuntimeException('La commande n\'est pas encore payée');
        }

        if ($order->isCancelled()) {
            throw new \RuntimeException('Cette commande a été annulée');
        }

        if ($order->isDelivered()) {
            throw new \RuntimeException('La livraison est déjà confirmée par le client');
        }

        $path = $photo->store('delivery-proofs', 'public');
        $previous = $order->delivery_proof_path;
        $isFirstProof = !$order->hasDeliveryProof();

        $order->update([
            'delivery_proof_path' => $path,
            'delivery_proof_at' => now(),
            'vendor_status' => self::VENDOR_STATUS_DELIVERED,
            'vendor_delivered_at' => now(),
        ]);

        // Une nouvelle preuve remplace la précédente : pas de fichier orphelin.
        if ($previous && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        if ($isFirstProof) {
            $order->user?->notify(new DeliveryProofSubmittedNotification($order->fresh()));
        }
    }

    /**
     * Le client confirme la réception : commande « livrée » et séquestre versé
     * sur le solde disponible du vendeur. $automatic : clôture d'office.
     */
    public function confirmReceptionByClient(Order $order, bool $automatic = false): void
    {
        if ($order->isDelivered()) {
            return;
        }

        if (!$order->canBeConfirmedByClient()) {
            throw new \RuntimeException(
                $order->hasDeliveryProof()
                    ? 'Cette commande ne peut pas être confirmée'
                    : 'Le vendeur n\'a pas encore déposé sa photo de livraison'
            );
        }

        if ($order->hasPendingRefund()) {
            throw new \RuntimeException('Une demande de remboursement est en cours d\'examen pour cette commande');
        }

        $released = DB::transaction(function () use ($order, $automatic) {
            $order->update([
                'status' => Order::STATUS_DELIVERED,
                'is_delivered' => true,
                'client_confirmed_at' => now(),
                'auto_confirmed_at' => $automatic ? now() : null,
                'escrow_released_at' => now(),
            ]);

            return $this->releaseEscrowToVendor($order);
        });

        foreach ($released as $vendorId => $amount) {
            $this->notifyVendor($vendorId, new OrderConfirmedVendorNotification($order->fresh(), $amount, $automatic));
        }
    }

    /** Clôture d'office : photo déposée depuis le délai, client silencieux. */
    public function autoConfirm(Order $order): bool
    {
        $order->loadMissing('refundRequest');

        if ($order->isDelivered() || $order->hasPendingRefund() || !$order->autoConfirmAt()?->isPast()) {
            return false;
        }

        $this->confirmReceptionByClient($order, automatic: true);

        return true;
    }

    public function acceptByVendor(Order $order, int $vendorId): void
    {
        if ($order->vendor_status !== self::VENDOR_STATUS_PENDING) {
            throw new \RuntimeException('La commande ne peut plus être acceptée');
        }

        $order->update([
            'vendor_status' => self::VENDOR_STATUS_ACCEPTED,
            'vendor_accepted_at' => now(),
        ]);
    }

    public function markAsPreparing(Order $order, int $vendorId): void
    {
        if ($order->vendor_status !== self::VENDOR_STATUS_ACCEPTED) {
            throw new \RuntimeException('La commande doit d\'abord être acceptée');
        }

        $order->update([
            'vendor_status' => self::VENDOR_STATUS_PREPARING,
            'vendor_preparing_at' => now(),
        ]);
    }

    public function markAsShipped(Order $order, int $vendorId): void
    {
        if ($order->vendor_status !== self::VENDOR_STATUS_PREPARING) {
            throw new \RuntimeException('La commande doit d\'abord être en préparation');
        }

        $order->update([
            'vendor_status' => self::VENDOR_STATUS_SHIPPED,
            'vendor_shipped_at' => now(),
        ]);
    }

    /** Commandes visibles par un vendeur : celles de ses boutiques (et les anciennes multi-boutiques). */
    public function vendorOrdersQuery(int $vendorId)
    {
        $shopIds = Shop::where('user_id', $vendorId)->pluck('id');

        return Order::query()->where(function ($query) use ($vendorId, $shopIds) {
            $query->whereIn('shop_id', $shopIds)
                ->orWhere(fn ($legacy) => $legacy->whereNull('shop_id')
                    ->whereHas('products', fn ($q) => $q->where('user_id', $vendorId)));
        });
    }

    public function vendorOwns(Order $order, int $vendorId): bool
    {
        if ($order->shop_id) {
            return (int) $order->shop?->user_id === $vendorId;
        }

        return $order->products()->where('user_id', $vendorId)->exists();
    }

    /**
     * Répartition du paiement en ligne entre vendeurs et plateforme.
     *
     * @return array<int,array{fee:int,vendor_amount:int}>
     */
    private function vendorShares(Order $order): array
    {
        if ($order->shop_id) {
            $vendorId = (int) $order->shop?->user_id;

            return $vendorId ? [$vendorId => [
                'fee' => (int) $order->service_fee,
                'vendor_amount' => $order->refundableAmount(),
            ]] : [];
        }

        // Anciennes commandes : commission prélevée sur la part de chaque vendeur.
        $shares = [];

        foreach ($order->products()->get()->groupBy('user_id') as $vendorId => $products) {
            $subtotal = $products->sum(fn ($p) => (float) $p->pivot->price * (int) $p->pivot->quantity);
            $fee = (int) round($subtotal * self::LEGACY_FEE_PERCENT / 100);

            $shares[(int) $vendorId] = [
                'fee' => $fee,
                'vendor_amount' => (int) round($subtotal - $fee),
            ];
        }

        return $shares;
    }

    /** Exposé pour les remboursements : même répartition, en sens inverse. */
    public function vendorSharesFor(Order $order): array
    {
        return $this->vendorShares($order);
    }

    /** @return array<int,int> montant mis en séquestre, par vendeur */
    private function creditVendorPendingBalance(Order $order): array
    {
        $credited = [];
        $fees = 0;
        $vendorTotal = 0;

        foreach ($this->vendorShares($order) as $vendorId => $share) {
            $fees += $share['fee'];
            $vendorTotal += $share['vendor_amount'];
            $credited[$vendorId] = $share['vendor_amount'];

            if ($share['vendor_amount'] > 0) {
                VendorBalance::initForUser($vendorId)->addPending(
                    $share['vendor_amount'],
                    "Commande #{$order->order_number} (en attente de livraison)",
                    $order
                );
            }
        }

        $order->update(['platform_fee' => $fees, 'vendor_amount' => $vendorTotal]);

        return $credited;
    }

    /** @return array<int,int> montant libéré, par vendeur */
    private function releaseEscrowToVendor(Order $order): array
    {
        $released = [];

        foreach ($this->vendorShares($order) as $vendorId => $share) {
            if ($share['vendor_amount'] > 0) {
                VendorBalance::initForUser($vendorId)->releaseToAvailable(
                    $share['vendor_amount'],
                    "Paiement libéré - Commande #{$order->order_number}",
                    $order
                );
            }

            $released[$vendorId] = $share['vendor_amount'];
        }

        return $released;
    }

    private function generateReceipt(Order $order): void
    {
        try {
            app(ReceiptService::class)->refresh($order);
        } catch (\Throwable $e) {
            // Un reçu manquant ne bloque jamais l'encaissement : il est
            // régénéré au premier téléchargement.
            Log::warning('Order.receipt_generation_failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** @param array<int,int> $credited */
    private function notifyPayment(Order $order, array $credited): void
    {
        $order->user?->notify(new OrderPaidClientNotification($order));

        foreach (array_keys($credited) as $vendorId) {
            $this->notifyVendor($vendorId, new OrderPaidVendorNotification($order));
        }
    }

    private function notifyVendor(int $vendorId, $notification): void
    {
        User::find($vendorId)?->notify($notification);
    }

    private function generateOrderNumber(): string
    {
        do {
            $reference = 'CMD-' . strtoupper(Str::random(10));
        } while (Order::where('order_number', $reference)->exists());

        return $reference;
    }
}
