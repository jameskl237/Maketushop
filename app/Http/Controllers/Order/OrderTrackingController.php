<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderMessenger;
use App\Services\Order\OrderService;
use App\Services\Receipt\ReceiptService;
use App\Services\Refund\RefundService;
use App\Support\MediaUrl;
use App\Support\OrderPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * Espace client : historique des achats, suivi, message WhatsApp à la
 * boutique, confirmation de réception et demande de remboursement.
 */
class OrderTrackingController extends Controller
{
    public function __construct(
        private OrderService $orders,
        private ReceiptService $receipts,
        private RefundService $refunds,
        private OrderMessenger $messenger
    ) {
    }

    public function index()
    {
        $orders = Order::where('user_id', Auth::id())
            ->with(['shop', 'products.medias', 'refundRequest'])
            ->latest()
            ->paginate(15)
            ->through(fn (Order $order) => $this->summary($order));

        return Inertia::render('Orders/Index', ['orders' => $orders]);
    }

    public function show(Order $order)
    {
        $this->authorizeOwner($order);

        $order->load(['shop.user', 'products.medias', 'payment', 'refundRequest']);
        $shop = $order->shop;

        return Inertia::render('Orders/Track', [
            'order' => array_merge($this->summary($order), [
                'customer_name' => trim($order->customer_first_name . ' ' . $order->customer_last_name),
                'delivery_address' => $order->delivery_address,
                'phone_number' => $order->phone_number,
                'items' => $order->products->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'image' => $this->productImage($p),
                    'quantity' => (int) $p->pivot->quantity,
                    'price' => (float) $p->pivot->price,
                ]),
                'delivery_proof_url' => $order->delivery_proof_path ? MediaUrl::from($order->delivery_proof_path) : null,
                'refund' => $order->refundRequest ? [
                    'status' => $order->refundRequest->status,
                    'amount' => $order->refundRequest->amount,
                    'admin_notes' => $order->refundRequest->admin_notes,
                    'requested_at' => $order->refundRequest->created_at,
                ] : null,
                'payment_status' => $order->payment?->status,
            ]),
            'shop' => $shop ? [
                'id' => $shop->id,
                'name' => $shop->name,
                'logo' => $shop->logo_url,
                'phone' => $shop->phone ?: $shop->user?->phone,
                'city' => $shop->city,
                'district' => $shop->district,
                'address' => $shop->address,
                'full_address' => $shop->fullAddress(),
                'maps_url' => $shop->mapsLink(),
                'url' => route('shops.show', ['shop' => $shop->id]),
            ] : null,
            'whatsapp' => $order->isPaid() ? [
                'vendor_url' => $this->messenger->vendorWhatsappUrl($order),
                'message' => $this->messenger->vendorMessage($order),
                'notified_at' => $order->vendor_notified_at,
            ] : null,
            'receipt' => $order->isPaid() ? [
                'download_url' => route('orders.receipt', $order->id),
            ] : null,
            'placed' => request()->boolean('placed'),
        ]);
    }

    /** Téléchargement du reçu : propriétaire connecté, ou lien signé partagé. */
    public function receipt(Request $request, Order $order)
    {
        if (!$request->hasValidSignature() && Auth::id() !== $order->user_id) {
            abort(403, 'Ce reçu ne vous appartient pas.');
        }

        if (!$order->isPaid()) {
            abort(404, 'Aucun reçu : cette commande n\'est pas payée.');
        }

        return response($this->receipts->content($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $this->receipts->filename($order) . '"',
        ]);
    }

    public function confirmReception(Order $order)
    {
        $this->authorizeOwner($order);

        try {
            $this->orders->confirmReceptionByClient($order);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Réception confirmée. Merci pour votre achat !');
    }

    public function requestRefund(Request $request, Order $order)
    {
        $this->authorizeOwner($order);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->refunds->request($order, Auth::user(), $validated['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Demande de remboursement envoyée. L\'administration vous répondra rapidement.');
    }

    /** Le client vient d'ouvrir le message WhatsApp destiné à la boutique. */
    public function vendorNotified(Order $order)
    {
        $this->authorizeOwner($order);
        $this->orders->markVendorNotified($order);

        return response()->noContent();
    }

    /**
     * Lien envoyé au vendeur dans le message WhatsApp : balises Open Graph pour
     * l'aperçu (mascotte), puis redirection vers la commande dans son espace.
     */
    public function vendorLink(Order $order)
    {
        $order->loadMissing('shop');

        return view('share', [
            'title' => '🛍️ Nouvelle commande ' . $order->order_number,
            'description' => sprintf(
                '%s — %s. Ouvrez la commande dans votre espace vendeur MaketuShop.',
                $order->shop?->name ?? 'MaketuShop',
                $order->isCashOnDelivery() ? 'paiement à la livraison' : 'payée en ligne'
            ),
            'image' => asset('images/Maketu_panier.png'),
            'url' => route('backoffice.supplier.orders.show', $order->id),
        ]);
    }

    private function summary(Order $order): array
    {
        return OrderPresenter::clientSummary($order);
    }

    private function productImage($product): ?string
    {
        return OrderPresenter::productImage($product);
    }

    private function authorizeOwner(Order $order): void
    {
        abort_unless($order->user_id === Auth::id(), 403, 'Cette commande ne vous appartient pas.');
    }
}
