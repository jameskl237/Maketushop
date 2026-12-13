<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Shop;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentManager;
use App\Support\OrderPricing;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Commande sur la plateforme, une boutique à la fois :
 *   1. coordonnées + livraison ou retrait en boutique ;
 *   2. paiement complet en ligne, ou à la livraison (frais de livraison en ligne) ;
 *   3. redirection vers Fapshi pour le montant + 4 % de frais de service.
 */
class CheckoutController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private PaymentManager $paymentManager
    ) {
    }

    public function productMethod(Product $product)
    {
        $product->load(['shop', 'medias:id,product_id,url,type,is_principal']);

        abort_unless($product->shop, 404);

        return Inertia::render('Payments/Method', [
            'context' => 'product',
            'shop' => $this->shopPayload($product->shop),
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => (int) round((float) $product->price),
                'image' => $product->medias->where('type', 'image')->sortByDesc('is_principal')->first()?->full_url,
            ],
            'checkout' => $this->checkoutPayload(),
        ]);
    }

    public function cartMethod(Request $request)
    {
        $shop = Shop::find($request->integer('shop'));

        if (!$shop) {
            return redirect()->route('cart.index')
                ->with('error', 'Choisissez la boutique à commander depuis votre panier.');
        }

        return Inertia::render('Payments/Method', [
            'context' => 'cart',
            'shop' => $this->shopPayload($shop),
            'product' => null,
            'checkout' => $this->checkoutPayload(),
        ]);
    }

    public function checkoutProduct(Request $request, Product $product)
    {
        $validated = $request->validate($this->rules() + [
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ], $this->messages());

        abort_unless($product->shop, 404);

        return $this->place($product->shop, $validated, [[
            'product_id' => $product->id,
            'quantity' => (int) ($validated['quantity'] ?? 1),
        ]]);
    }

    public function checkoutCart(Request $request)
    {
        $validated = $request->validate($this->rules() + [
            'shop_id' => ['required', 'integer', 'exists:shops,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ], $this->messages());

        $items = collect($validated['items'])
            ->map(fn ($item) => ['product_id' => (int) $item['id'], 'quantity' => (int) $item['quantity']])
            ->all();

        return $this->place(Shop::findOrFail($validated['shop_id']), $validated, $items);
    }

    private function place(Shop $shop, array $validated, array $items)
    {
        $fulfillment = $validated['fulfillment'];
        $mode = $fulfillment === OrderPricing::FULFILLMENT_PICKUP ? OrderPricing::MODE_ONLINE : $validated['payment_mode'];

        $foreign = Product::whereIn('id', array_column($items, 'product_id'))->where('shop_id', '!=', $shop->id)->exists();
        if ($foreign) {
            return back()->with('error', 'Votre commande contient des articles d\'une autre boutique. Commandez boutique par boutique depuis le panier.');
        }

        try {
            $order = $this->orderService->createOrder(Auth::id(), $shop, $validated, $items, $fulfillment, $mode);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Paiement à la livraison sans frais de livraison : rien à payer en ligne.
        if ($order->amount_online === 0) {
            $this->orderService->markAsPaid($order);

            return redirect()->route('orders.track', ['order' => $order->id, 'placed' => 1])
                ->with('success', 'Commande enregistrée ! Prévenez maintenant la boutique sur WhatsApp.');
        }

        if (!$this->paymentManager->isOnlineConfigured()) {
            $order->delete();

            return back()->with('error', $this->paymentManager->notConfiguredMessage());
        }

        try {
            $result = $this->paymentManager->checkoutOrder($order, customer: [
                'email' => Auth::user()->email,
                'phone' => PhoneNumber::toE164($validated['phone_number']),
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'user_id' => Auth::id(),
            ]);

            return Inertia::location($result['payment_url']);
        } catch (\Throwable $e) {
            $order->products()->detach();
            $order->delete();

            return back()->with('error', 'Erreur de paiement : ' . $e->getMessage());
        }
    }

    private function shopPayload(Shop $shop): array
    {
        return [
            'id' => $shop->id,
            'name' => $shop->name,
            'logo' => $shop->logo_url,
            'city' => $shop->city,
            'district' => $shop->district,
            'address' => $shop->fullAddress(),
            'delivery_fee' => (int) $shop->delivery_fee,
        ];
    }

    private function checkoutPayload(): array
    {
        return [
            'fee_percent' => OrderPricing::feePercent(),
            'online_available' => $this->paymentManager->isOnlineConfigured(),
            'refund_after_days' => (int) config('payments.refund_after_days', 7),
        ];
    }

    private function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'max:20'],
            'fulfillment' => ['required', Rule::in([OrderPricing::FULFILLMENT_DELIVERY, OrderPricing::FULFILLMENT_PICKUP])],
            'delivery_address' => ['nullable', 'required_if:fulfillment,' . OrderPricing::FULFILLMENT_DELIVERY, 'string', 'max:500'],
            'payment_mode' => ['required', Rule::in([OrderPricing::MODE_ONLINE, OrderPricing::MODE_COD])],
        ];
    }

    private function messages(): array
    {
        return [
            'delivery_address.required_if' => 'Indiquez l\'adresse de livraison.',
            'fulfillment.required' => 'Choisissez la livraison ou le retrait en boutique.',
            'payment_mode.required' => 'Choisissez quand payer.',
        ];
    }
}
