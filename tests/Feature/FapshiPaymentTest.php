<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FapshiPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.provider' => null,
            'services.fapshi.api_user' => 'test-user',
            'services.fapshi.api_key' => 'test-key',
            'services.fapshi.mode' => 'sandbox',
            'services.fapshi.base_url' => null,
            'services.fapshi.webhook_secret' => 'wh-secret',
        ]);
    }

    private function makeProduct(int $price = 5000): Product
    {
        $supplier = User::factory()->create(['role' => User::ROLE_SUPPLIER]);
        $shop = Shop::create([
            'name' => 'Boutique Test',
            'description' => 'Test',
            'city' => 'Douala',
            'district' => 'Akwa',
            'phone' => '690000000',
            'user_id' => $supplier->id,
        ]);
        $category = Category::create(['name' => 'Divers', 'slug' => 'divers-' . uniqid()]);

        return Product::factory()->create([
            'price' => (string) $price,
            'in_stock' => true,
            'user_id' => $supplier->id,
            'shop_id' => $shop->id,
            'category_id' => $category->id,
        ]);
    }

    private function checkout(Product $product): array
    {
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);

        $response = $this->actingAs($buyer)
            ->post(route('checkout.product', $product), [
                'first_name' => 'Awa',
                'last_name' => 'Ngono',
                'delivery_address' => 'Akwa, Douala',
                'phone_number' => '670000000',
                'fulfillment' => 'pickup',
                'payment_mode' => 'online',
            ], ['X-Inertia' => 'true']);

        return [$buyer, $response];
    }

    public function test_online_payment_is_disabled_without_fapshi_keys(): void
    {
        $this->assertTrue(app(\App\Services\Payment\PaymentManager::class)->isOnlineConfigured());

        config(['services.fapshi.api_key' => '']);
        $this->app->forgetInstance(\App\Services\Payment\PaymentManager::class);
        $this->app->forgetInstance(\App\Services\Fapshi\FapshiService::class);
        $this->assertFalse(app(\App\Services\Payment\PaymentManager::class)->isOnlineConfigured());
    }

    public function test_checkout_redirects_to_fapshi_and_webhook_marks_order_paid(): void
    {
        Http::fake([
            'sandbox.fapshi.com/initiate-pay' => Http::response([
                'message' => 'Request successful',
                'link' => 'https://checkout.fapshi.com/payment/abc123',
                'transId' => 'll7J2fl4',
                'dateInitiated' => '2026-12-13T11:34:04.450Z',
            ]),
            'sandbox.fapshi.com/payment-status/*' => function () {
                $payment = Payment::first();

                return Http::response([
                    'transId' => 'll7J2fl4',
                    'status' => 'SUCCESSFUL',
                    'medium' => 'orange money',
                    'amount' => 5200,
                    'revenue' => 5044,
                    'externalId' => $payment->transaction_id,
                ]);
            },
        ]);

        $product = $this->makeProduct(5000);
        [, $response] = $this->checkout($product);

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', 'https://checkout.fapshi.com/payment/abc123');

        $payment = Payment::firstOrFail();
        $this->assertSame('fapshi', $payment->provider);
        $this->assertSame('ll7J2fl4', $payment->provider_reference);
        // Prix + 4 % de frais de service.
        $this->assertSame(5200, $payment->amount);

        Http::assertSent(function (HttpRequest $request) use ($payment) {
            return $request->url() === 'https://sandbox.fapshi.com/initiate-pay'
                && $request->header('apiuser')[0] === 'test-user'
                && $request->header('apikey')[0] === 'test-key'
                && $request['amount'] === 5200
                && $request['externalId'] === $payment->transaction_id
                && str_contains($request['redirectUrl'], '/payments/callback');
        });

        // Mauvais secret : refusé, rien n'est finalisé.
        $this->postJson(route('fapshi.webhook'), ['transId' => 'll7J2fl4', 'status' => 'SUCCESSFUL'], ['x-wh-secret' => 'nope'])
            ->assertStatus(401);
        $this->assertFalse($payment->fresh()->isSuccess());

        $this->postJson(route('fapshi.webhook'), ['transId' => 'll7J2fl4', 'status' => 'SUCCESSFUL'], ['x-wh-secret' => 'wh-secret'])
            ->assertOk();

        $payment->refresh();
        $this->assertTrue($payment->isSuccess());
        $this->assertSame('ORANGE_MONEY', $payment->payment_method);

        $order = Order::firstOrFail();
        $this->assertTrue((bool) $order->is_paid);
        $this->assertSame('fapshi', $order->payment_method);
    }

    public function test_failed_attempt_stays_pending_and_expired_link_fails(): void
    {
        $status = 'FAILED';

        Http::fake([
            'sandbox.fapshi.com/initiate-pay' => Http::response([
                'link' => 'https://checkout.fapshi.com/payment/xyz',
                'transId' => 'tr4ns',
            ]),
            'sandbox.fapshi.com/payment-status/*' => function () use (&$status) {
                return Http::response(['transId' => 'tr4ns', 'status' => $status, 'amount' => 5200]);
            },
        ]);

        $product = $this->makeProduct(5000);
        $this->checkout($product);
        $payment = Payment::firstOrFail();

        // Retour navigateur après un échec : le client peut réessayer sur le lien.
        $this->get(route('payments.callback', ['transaction_id' => $payment->transaction_id]))->assertRedirect();
        $this->assertTrue($payment->fresh()->isPending());

        $status = 'EXPIRED';
        $this->artisan('fapshi:reconcile')->assertSuccessful();
        // Créé il y a moins de 2 minutes : pas encore revérifié par la tâche planifiée.
        $this->assertTrue($payment->fresh()->isPending());

        $this->postJson(route('fapshi.webhook'), ['transId' => 'tr4ns'], ['x-wh-secret' => 'wh-secret'])->assertOk();
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertFalse((bool) Order::firstOrFail()->is_paid);
    }

    public function test_amount_below_fapshi_minimum_is_rejected(): void
    {
        Http::fake();

        $product = $this->makeProduct(50);
        [, $response] = $this->checkout($product);

        $response->assertSessionHas('error');
        Http::assertNothingSent();
        $this->assertSame(0, Order::count());
    }
}
