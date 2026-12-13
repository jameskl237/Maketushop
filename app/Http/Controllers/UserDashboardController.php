<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class UserDashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        // Achats : commandes payées (ou en cours de paiement), avec la boutique.
        $orders = Order::with(['shop', 'products.medias', 'refundRequest'])
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('is_paid', true)->orWhere('created_at', '>=', now()->subDay()))
            ->latest()
            ->get()
            ->map(fn (Order $order) => \App\Support\OrderPresenter::clientSummary($order) + [
                'products' => $order->products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
            ]);

        // Favoris produits
        $favoriteProducts = Product::query()
            ->whereIn('id', $user->favoriteProductIds())
            ->with([
                'shop:id,name,city,logo',
                'medias:id,product_id,url,type,is_principal',
            ])
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'type' => 'product',
                'name' => $p->name,
                'price' => $p->price,
                'shop' => $p->shop?->name,
                'image' => optional($p->medias->firstWhere('is_principal', true) ?? $p->medias->first())?->full_url,
            ]);

        // Favoris services
        $favoriteServices = Service::query()
            ->whereIn('id', $user->favoriteServiceIds())
            ->with([
                'shop:id,name,city,logo',
                'medias:id,service_id,url,type,is_principal',
            ])
            ->get()
            ->map(fn (Service $s) => [
                'id' => $s->id,
                'type' => 'service',
                'name' => $s->title,
                'price' => $s->quote_only ? null : $s->price,
                'quote_only' => (bool) $s->quote_only,
                'shop' => $s->shop?->name,
                'image' => optional($s->medias->firstWhere('is_principal', true) ?? $s->medias->first())?->full_url,
            ]);

        // Demandes de devis envoyées
        $quoteRequests = QuoteRequest::query()
            ->where('user_id', $user->id)
            ->with('service:id,title,shop_id')
            ->latest()
            ->get()
            ->map(fn (QuoteRequest $q) => [
                'id' => $q->id,
                'service_id' => $q->service_id,
                'service_title' => $q->service?->title,
                'budget' => $q->budget,
                'message' => $q->message,
                'status' => $q->status,
                'created_at' => $q->created_at,
            ]);

        return Inertia::render('Dashboard', [
            'orders' => $orders,
            'favorites' => $favoriteProducts->concat($favoriteServices)->values(),
            'quoteRequests' => $quoteRequests,
        ]);
    }

    /**
     * Confirmation de réception par l'acheteur.
     *
     * Passe par OrderService : forcer le statut ici laisserait l'escrow du
     * vendeur bloqué et court-circuiterait l'exigence de preuve de livraison.
     */
    public function markAsDelivered(Order $order, \App\Services\Order\OrderService $orders)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        try {
            $orders->confirmReceptionByClient($order);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Réception confirmée. Le vendeur a été payé, merci !');
    }
}
