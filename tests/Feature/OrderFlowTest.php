<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Shop;
use App\Models\User;
use App\Models\VendorBalance;
use App\Notifications\OrderPaidVendorNotification;
use App\Services\Order\OrderMessenger;
use App\Services\Order\OrderService;
use App\Services\Refund\RefundService;
use App\Support\OrderPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Parcours complet : frais de service, paiement à la livraison, preuve, remboursement, retrait. */
class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $vendor;
    private User $client;
    private Shop $shop;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->vendor = User::factory()->create(['role' => User::ROLE_SUPPLIER]);
        $this->client = User::factory()->create(['role' => User::ROLE_USER]);
        $this->shop = Shop::create([
            'name' => 'Boutique Flow',
            'description' => 'Test',
            'city' => 'Douala',
            'district' => 'Akwa',
            'phone' => '690000000',
            'delivery_fee' => 1000,
            'user_id' => $this->vendor->id,
        ]);
        $category = Category::create(['name' => 'Divers', 'slug' => 'divers-' . uniqid()]);
        $this->product = Product::factory()->create([
            'price' => '10000',
            'in_stock' => true,
            'user_id' => $this->vendor->id,
            'shop_id' => $this->shop->id,
            'category_id' => $category->id,
        ]);
    }

    private function order(string $fulfillment, string $mode): Order
    {
        return app(OrderService::class)->createOrder(
            $this->client->id,
            $this->shop,
            ['first_name' => 'Awa', 'last_name' => 'Ngono', 'phone_number' => '670000000', 'delivery_address' => 'Akwa'],
            [['product_id' => $this->product->id, 'quantity' => 2]],
            $fulfillment,
            $mode,
        );
    }

    public function test_pricing_adds_four_percent_to_what_is_paid_online(): void
    {
        $this->assertSame(
            ['subtotal' => 20000, 'delivery_fee' => 1000, 'service_fee' => 840, 'amount_online' => 21840, 'cash_due' => 0, 'vendor_amount' => 21000, 'total' => 21000],
            OrderPricing::compute(20000, 1000, 'delivery', 'online')
        );
        // Paiement à la livraison : seuls les frais de livraison (+4 %) en ligne.
        $cod = OrderPricing::compute(20000, 1000, 'delivery', 'cod');
        $this->assertSame([1040, 20000, 40], [$cod['amount_online'], $cod['cash_due'], $cod['service_fee']]);
        // Retrait : pas de livraison, et pas de paiement à la livraison possible.
        $pickup = OrderPricing::compute(20000, 1000, 'pickup', 'cod');
        $this->assertSame([0, 20800, 0], [$pickup['delivery_fee'], $pickup['amount_online'], $pickup['cash_due']]);
    }

    public function test_cod_payment_notifies_vendor_and_whatsapp_message_says_cash_on_delivery(): void
    {
        Notification::fake();

        $order = $this->order('delivery', 'cod');
        app(OrderService::class)->markAsPaid($order);
        $order->refresh();

        Notification::assertSentTo($this->vendor, OrderPaidVendorNotification::class);
        $this->assertSame(1000, $order->refundableAmount());
        $this->assertSame(1000, VendorBalance::where('user_id', $this->vendor->id)->value('pending_balance'));

        $message = app(OrderMessenger::class)->vendorMessage($order);
        $this->assertStringContainsString('seuls les frais de livraison', $message);
        $this->assertStringContainsString('20 000 FCFA', $message);
        $this->assertStringContainsString('/v/' . $order->id, $message);
        $this->assertStringStartsWith('https://wa.me/237690000000?text=', app(OrderMessenger::class)->vendorWhatsappUrl($order));
    }

    public function test_proof_then_client_confirmation_releases_full_price_to_vendor(): void
    {
        Notification::fake();
        $order = $this->order('delivery', 'online');
        $service = app(OrderService::class);
        $service->markAsPaid($order);

        $this->actingAs($this->client)->post(route('orders.confirm', $order))->assertSessionHas('error');

        $this->actingAs($this->vendor)
            ->post(route('backoffice.supplier.orders.deliver', $order), ['proof' => UploadedFile::fake()->image('colis.jpg')])
            ->assertSessionHas('success');

        $this->actingAs($this->client)->post(route('orders.confirm', $order))->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::STATUS_DELIVERED, $order->status);
        $balance = VendorBalance::where('user_id', $this->vendor->id)->first();
        // 20 000 d'articles + 1 000 de livraison ; les 840 de frais restent à la plateforme.
        $this->assertSame(21000, $balance->available_balance);
        $this->assertSame(0, $balance->pending_balance);
        $this->assertSame(840, $order->platform_fee);
    }

    public function test_refund_only_after_seven_days_and_excludes_service_fee(): void
    {
        Notification::fake();
        $order = $this->order('delivery', 'online');
        app(OrderService::class)->markAsPaid($order);

        $this->actingAs($this->client)->post(route('orders.refund', $order))->assertSessionHas('error');

        $this->travel(8)->days();

        $this->actingAs($this->client)->post(route('orders.refund', $order), ['reason' => 'Rien reçu'])->assertSessionHas('success');
        $refund = RefundRequest::firstOrFail();
        $this->assertSame(21000, (int) $refund->amount);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        app(RefundService::class)->markAsRefunded($refund, $admin);

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(0, VendorBalance::where('user_id', $this->vendor->id)->value('pending_balance'));
    }

    public function test_withdrawal_cannot_exceed_available_balance(): void
    {
        VendorBalance::initForUser($this->vendor->id)->update(['available_balance' => 5000]);

        $this->actingAs($this->vendor)
            ->post(route('backoffice.supplier.wallet.withdrawal'), ['amount' => 6000, 'phone_number' => '690000000', 'operator' => 'MTN_MOMO'])
            ->assertSessionHas('error');

        $this->actingAs($this->vendor)
            ->post(route('backoffice.supplier.wallet.withdrawal'), ['amount' => 5000, 'phone_number' => '690000000', 'operator' => 'MTN_MOMO'])
            ->assertSessionHas('success');

        $this->assertSame(0, VendorBalance::where('user_id', $this->vendor->id)->value('available_balance'));
    }
}
