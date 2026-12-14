<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiFillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-test',
            'services.gemini.fallback_models' => [],
            'services.gemini.per_minute' => 100,
            'services.gemini.per_day' => 1000,
        ]);
    }

    private function makeSupplierWithShop(): array
    {
        $supplier = User::factory()->create(['role' => User::ROLE_SUPPLIER]);
        $shop = Shop::create([
            'name' => 'Mode Akwa',
            'description' => 'Vêtements et chaussures',
            'city' => 'Douala',
            'district' => 'Akwa',
            'phone' => '690000000',
            'user_id' => $supplier->id,
        ]);

        return [$supplier, $shop];
    }

    private function fakeGemini(array $answer, int $status = 200): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response($status === 200 ? [
                'candidates' => [['content' => ['parts' => [['text' => json_encode($answer)]]]]],
            ] : ['error' => ['message' => 'boom']], $status),
        ]);
    }

    private function url(Shop $shop, string $kind = 'product'): string
    {
        return route('backoffice.supplier.shops.ai-fill', ['shop' => $shop->id, 'kind' => $kind]);
    }

    public function test_suggest_completes_the_form_and_cleans_the_answer(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        $category = Category::create(['name' => 'Chaussures', 'slug' => 'chaussures']);

        $this->fakeGemini([
            'name' => 'Baskets Nike Air Force 1',
            'description' => str_repeat('a', 400),
            'long_description' => '<b>Baskets</b> blanches en cuir.',
            'price' => 35000,
            'promotion_price' => 40000, // supérieure au prix : rejetée
            'quantity' => -3,           // négative : rejetée
            'origin' => 'imported',
            'in_stock' => true,
            'category_id' => $category->id,
            'price_is_estimate' => true,
            'warnings' => ['Vérifiez la pointure.'],
        ]);

        $response = $this->actingAs($supplier)->postJson($this->url($shop), [
            'mode' => 'suggest',
            'fields' => ['name' => 'Air Force 1'],
            'locale' => 'fr',
        ]);

        $response->assertOk()
            ->assertJsonPath('fields.name', 'Baskets Nike Air Force 1')
            ->assertJsonPath('fields.long_description', 'Baskets blanches en cuir.')
            ->assertJsonPath('fields.category_id', $category->id)
            ->assertJsonPath('fields.origin', 'imported')
            ->assertJsonPath('price_is_estimate', true)
            ->assertJsonPath('warnings.0', 'Vérifiez la pointure.')
            ->assertJsonMissingPath('fields.promotion_price')
            ->assertJsonMissingPath('fields.quantity');

        $this->assertSame(255, mb_strlen($response->json('fields.description')));

        Http::assertSent(function (HttpRequest $request) {
            $prompt = $request['system_instruction']['parts'][0]['text'];

            return str_contains($request->url(), 'models/gemini-test:generateContent')
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && str_contains($prompt, 'Mode Akwa')
                && str_contains($prompt, 'Chaussures')
                && str_contains($request['contents'][0]['parts'][0]['text'], 'Air Force 1');
        });
    }

    public function test_unknown_category_is_dropped(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        $this->fakeGemini(['name' => 'Sac', 'category_id' => 999, 'price_is_estimate' => false, 'warnings' => []]);

        $this->actingAs($supplier)
            ->postJson($this->url($shop), ['mode' => 'suggest', 'fields' => ['name' => 'Sac']])
            ->assertOk()
            ->assertJsonMissingPath('fields.category_id');
    }

    public function test_image_mode_sends_the_photo(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        $this->fakeGemini(['name' => 'Robe en pagne', 'price_is_estimate' => false, 'warnings' => []]);

        $this->actingAs($supplier)
            ->post($this->url($shop), [
                'mode' => 'image',
                'image' => UploadedFile::fake()->image('robe.jpg', 800, 600),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('fields.name', 'Robe en pagne');

        Http::assertSent(fn (HttpRequest $request) => ($request['contents'][0]['parts'][1]['inline_data']['mime_type'] ?? null) === 'image/jpeg');
    }

    public function test_voice_mode_returns_the_transcript(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        $this->fakeGemini([
            'transcript' => 'Chaussures cuir, 15 000 francs, j’en ai 4.',
            'name' => 'Chaussures en cuir',
            'price' => 15000,
            'quantity' => 4,
            'price_is_estimate' => false,
            'warnings' => [],
        ]);

        $audio = UploadedFile::fake()->createWithContent('description.wav', 'RIFF....WAVEfmt ');

        $this->actingAs($supplier)
            ->post($this->url($shop), ['mode' => 'voice', 'audio' => $audio], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('transcript', 'Chaussures cuir, 15 000 francs, j’en ai 4.')
            ->assertJsonPath('fields.price', 15000)
            ->assertJsonPath('fields.quantity', 4);

        Http::assertSent(fn (HttpRequest $request) => ($request['contents'][0]['parts'][1]['inline_data']['mime_type'] ?? null) === 'audio/wav');
    }

    public function test_suggest_needs_something_to_start_from(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        Http::fake();

        $this->actingAs($supplier)
            ->postJson($this->url($shop), ['mode' => 'suggest', 'fields' => ['price' => '1000']])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_other_suppliers_cannot_use_the_shop(): void
    {
        [, $shop] = $this->makeSupplierWithShop();
        $intruder = User::factory()->create(['role' => User::ROLE_SUPPLIER]);
        Http::fake();

        $this->actingAs($intruder)
            ->postJson($this->url($shop), ['mode' => 'suggest', 'fields' => ['name' => 'X']])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_quota_exceeded_is_reported_politely(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        $this->fakeGemini([], 429);

        $this->actingAs($supplier)
            ->postJson($this->url($shop), ['mode' => 'suggest', 'fields' => ['name' => 'Sac'], 'locale' => 'fr'])
            ->assertStatus(429)
            ->assertJsonPath('message', __('ai.errors.quota', [], 'fr'));
    }

    public function test_missing_api_key_returns_503(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        config(['services.gemini.api_key' => null]);
        Http::fake();

        $this->actingAs($supplier)
            ->postJson($this->url($shop), ['mode' => 'suggest', 'fields' => ['name' => 'Sac']])
            ->assertStatus(503);

        Http::assertNothingSent();
    }

    public function test_improve_only_returns_texts(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        $this->fakeGemini([
            'name' => 'Sac à main en cuir véritable',
            'description' => 'Un sac élégant pour tous les jours.',
            'long_description' => 'Sac en cuir, fermeture éclair, deux poches intérieures.',
            'price' => 1, // l'IA ne doit pas toucher au prix en mode « améliorer »
            'quantity' => 99,
            'price_is_estimate' => false,
            'warnings' => [],
        ]);

        $response = $this->actingAs($supplier)->postJson($this->url($shop), [
            'mode' => 'improve',
            'fields' => ['name' => 'sac cuir', 'description' => 'bon sac', 'price' => '20000'],
        ]);

        $response->assertOk()
            ->assertJsonPath('fields.name', 'Sac à main en cuir véritable')
            ->assertJsonMissingPath('fields.price')
            ->assertJsonMissingPath('fields.quantity');
    }

    public function test_service_form_is_filled_with_service_fields(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        $this->fakeGemini([
            'title' => 'Création de logo professionnel',
            'description' => 'Un logo unique pour votre marque.',
            'quote_only' => true,
            'price' => 25000, // ignoré : sur devis
            'city' => 'Douala',
            'price_is_estimate' => false,
            'warnings' => [],
        ]);

        $response = $this->actingAs($supplier)->postJson($this->url($shop, 'service'), [
            'mode' => 'suggest',
            'fields' => ['title' => 'logo'],
        ]);

        $response->assertOk()
            ->assertJsonPath('fields.title', 'Création de logo professionnel')
            ->assertJsonPath('fields.quote_only', true)
            ->assertJsonPath('fields.city', 'Douala')
            ->assertJsonMissingPath('fields.price')
            ->assertJsonMissingPath('fields.name');

        Http::assertSent(fn (HttpRequest $request) => str_contains(
            $request['system_instruction']['parts'][0]['text'],
            'Règles du service',
        ));
    }

    public function test_unknown_kind_is_rejected(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();

        $this->actingAs($supplier)
            ->postJson("/backoffice/supplier/shops/{$shop->id}/ai-fill/user", ['mode' => 'suggest'])
            ->assertNotFound();
    }

    public function test_falls_back_to_the_second_model_when_the_first_is_overloaded(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        config(['services.gemini.fallback_models' => ['gemini-secours']]);

        Http::fake([
            '*/models/gemini-test:*' => Http::response(['error' => ['message' => 'high demand']], 503),
            '*/models/gemini-secours:*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'name' => 'Pagne wax', 'price_is_estimate' => false, 'warnings' => [],
                ])]]]]],
            ]),
        ]);

        $this->actingAs($supplier)
            ->postJson($this->url($shop), ['mode' => 'suggest', 'fields' => ['name' => 'pagne']])
            ->assertOk()
            ->assertJsonPath('fields.name', 'Pagne wax');

        Http::assertSentCount(2);
    }

    public function test_says_the_ai_is_busy_when_every_model_is_overloaded(): void
    {
        [$supplier, $shop] = $this->makeSupplierWithShop();
        config(['services.gemini.fallback_models' => ['gemini-secours-1', 'gemini-secours-2']]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'high demand']], 503)]);

        $this->actingAs($supplier)
            ->postJson($this->url($shop), ['mode' => 'suggest', 'fields' => ['name' => 'pagne'], 'locale' => 'fr'])
            ->assertStatus(503)
            ->assertJsonPath('message', __('ai.errors.busy', [], 'fr'));

        Http::assertSentCount(3);
    }
}
