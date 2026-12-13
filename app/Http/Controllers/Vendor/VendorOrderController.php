<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderMessenger;
use App\Services\Order\OrderService;
use App\Support\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class VendorOrderController extends Controller
{
    /** Onglets de la liste : clé => [libellé, filtre]. */
    private const TABS = [
        'todo' => 'À livrer',
        'awaiting' => 'Attente client',
        'delivered' => 'Livrées',
        'cancelled' => 'Annulées',
        'all' => 'Toutes',
    ];

    public function __construct(
        private OrderService $orderService,
        private OrderMessenger $messenger
    ) {
    }

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'todo';
        $base = fn () => $this->orderService->vendorOrdersQuery(Auth::id());

        $orders = $this->applyTab($base(), $tab)
            ->with(['shop:id,name', 'products.medias', 'refundRequest'])
            ->latest('paid_at')
            ->latest()
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Order $order) => $this->summary($order));

        $counts = collect(self::TABS)->keys()
            ->mapWithKeys(fn ($key) => [$key => $this->applyTab($base(), $key)->count()]);

        return Inertia::render('Backoffice/Vendor/Orders', [
            'orders' => $orders,
            'tab' => $tab,
            'tabs' => collect(self::TABS)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'count' => $counts[$key],
            ])->values(),
        ]);
    }

    public function show(Order $order)
    {
        $this->authorizeVendor($order);

        $order->load(['shop', 'products.medias', 'refundRequest']);

        return Inertia::render('Backoffice/Vendor/OrderDetail', [
            'order' => array_merge($this->summary($order), [
                'customer_phone' => $order->phone_number,
                'delivery_address' => $order->delivery_address,
                'items' => $order->products->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'image' => $p->medias->where('type', 'image')->sortByDesc('is_principal')->first()?->full_url,
                    'quantity' => (int) $p->pivot->quantity,
                    'price' => (int) round((float) $p->pivot->price),
                ]),
                'proof_url' => $order->delivery_proof_path ? MediaUrl::from($order->delivery_proof_path) : null,
                'client_confirmed_at' => $order->client_confirmed_at,
                'auto_confirmed' => (bool) $order->auto_confirmed_at,
                'auto_confirm_at' => $order->autoConfirmAt(),
                'refund' => $order->refundRequest ? [
                    'status' => $order->refundRequest->status,
                    'amount' => $order->refundRequest->amount,
                    'reason' => $order->refundRequest->reason,
                ] : null,
            ]),
            'contact' => [
                'call_url' => 'tel:' . $order->phone_number,
            'whatsapp_url' => ($digits = ltrim(\App\Support\PhoneNumber::toE164($order->phone_number), '+')) !== ''
                ? 'https://wa.me/' . $digits
                : null,
                'whatsapp_confirm_url' => $order->hasDeliveryProof() && $order->isInProgress()
                    ? $this->messenger->clientWhatsappUrl($order)
                    : null,
            ],
        ]);
    }

    public function accept(Order $order)
    {
        $this->authorizeVendor($order);

        return $this->attempt(fn () => $this->orderService->acceptByVendor($order, Auth::id()), 'Commande acceptée.');
    }

    public function prepare(Order $order)
    {
        $this->authorizeVendor($order);

        return $this->attempt(fn () => $this->orderService->markAsPreparing($order, Auth::id()), 'Commande en préparation.');
    }

    public function ship(Order $order)
    {
        $this->authorizeVendor($order);

        return $this->attempt(fn () => $this->orderService->markAsShipped($order, Auth::id()), 'Commande expédiée.');
    }

    /**
     * Photo de la livraison (ou de la remise en boutique). Le paiement est
     * libéré quand le client confirme, ou d'office après le délai.
     */
    public function deliver(Request $request, Order $order)
    {
        $this->authorizeVendor($order);

        $validated = $request->validate([
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'proof.required' => 'Une photo de livraison est obligatoire.',
            'proof.image' => 'Le fichier doit être une image.',
            'proof.max' => 'L\'image ne doit pas dépasser 10 Mo.',
        ]);

        return $this->attempt(
            fn () => $this->orderService->attachDeliveryProof($order, Auth::id(), $validated['proof']),
            'Photo enregistrée. Demandez maintenant au client de confirmer la réception.'
        );
    }

    private function applyTab($query, string $tab)
    {
        return match ($tab) {
            'todo' => $query->where('status', Order::STATUS_IN_PROGRESS)->whereNull('delivery_proof_path'),
            'awaiting' => $query->where('status', Order::STATUS_IN_PROGRESS)->whereNotNull('delivery_proof_path'),
            'delivered' => $query->where('status', Order::STATUS_DELIVERED),
            'cancelled' => $query->where('status', Order::STATUS_CANCELLED),
            default => $query->where('is_paid', true),
        };
    }

    private function summary(Order $order): array
    {
        $first = $order->products->first();

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'shop_name' => $order->shop?->name,
            'customer_name' => trim($order->customer_first_name . ' ' . $order->customer_last_name),
            'first_item' => $first?->name,
            'cover' => $first?->medias?->where('type', 'image')->sortByDesc('is_principal')->first()?->full_url,
            'total_products' => $order->total_products,
            'fulfillment' => $order->fulfillment,
            'payment_mode' => $order->payment_mode,
            'subtotal' => (int) $order->subtotal,
            'delivery_fee' => (int) $order->delivery_fee,
            'earnings' => $order->shop_id ? $order->refundableAmount() : (int) $order->vendor_amount,
            'cash_due' => (int) $order->cash_due,
            'is_paid' => $order->isPaid(),
            'paid_at' => $order->paid_at,
            'created_at' => $order->created_at,
            'has_proof' => $order->hasDeliveryProof(),
            'proof_at' => $order->delivery_proof_at,
            'refund_pending' => $order->hasPendingRefund(),
        ];
    }

    private function attempt(callable $action, string $success)
    {
        try {
            $action();
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }

    private function authorizeVendor(Order $order): void
    {
        abort_unless($this->orderService->vendorOwns($order, Auth::id()), 403, 'Cette commande ne vous appartient pas.');
    }
}
