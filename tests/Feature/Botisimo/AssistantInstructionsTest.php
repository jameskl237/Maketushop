<?php

namespace Tests\Feature\Botisimo;

use App\Jobs\Botisimo\RefreshAssistantInstructions;
use App\Models\Shop;
use App\Models\ShopBot;
use App\Models\User;
use App\Services\Botisimo\AssistantInstructions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantInstructionsTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private ShopBot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://maketu.test',
            'botisimo.api_key' => 'bts_x',
            'botisimo.base_url' => 'https://botisimo.test',
            'botisimo.rate_limit.max_requests' => 1000,
            'botisimo.rate_limit.background_per_minute' => 1000,
            'botisimo.retry.max_attempts' => 1,
            'services.fapshi.api_user' => null,
            'services.fapshi.api_key' => null,
        ]);

        $vendor = User::factory()->create(['role' => 'supplier', 'is_vendeur' => true]);
        $this->shop = Shop::factory()->create(['user_id' => $vendor->id, 'name' => 'Chez Awa', 'city' => 'Douala', 'district' => 'Akwa']);
        $this->bot = ShopBot::create([
            'shop_id' => $this->shop->id,
            'botisimo_bot_id' => 'bot-1',
            'webhook_secret' => 's',
            'language' => 'fr',
            'delivery_policy' => 'Livraison 24 h à Douala',
        ]);
    }

    private function instructions(): string
    {
        return app(AssistantInstructions::class)->for($this->bot->fresh('shop'));
    }

    public function test_instructions_ground_answers_in_the_catalog(): void
    {
        $text = $this->instructions();

        $this->assertStringContainsString('« Chez Awa »', $text);
        $this->assertStringContainsString('Akwa, Douala', $text);
        $this->assertStringContainsString('Livraison 24 h à Douala', $text);
        $this->assertStringContainsString('cherche d\'abord dans le catalogue', $text);
        $this->assertStringContainsString("N'invente jamais un prix", $text);
        $this->assertStringContainsString("https://maketu.test/shops/{$this->shop->id}/chez-awa", $text);
        $this->assertStringContainsString("lien d'achat de l'article", $text);
    }

    public function test_only_whatsapp_ordering_is_offered_without_online_payment(): void
    {
        $text = $this->instructions();

        $this->assertStringContainsString('moyens de paiement disponibles', $text);
        $this->assertStringContainsString('Commande directement dans cette conversation WhatsApp', $text);
        $this->assertStringNotContainsString('Orange Money ou MTN Mobile Money', $text);
        $this->assertStringNotContainsString('Paiement à la livraison (espèces)', $text);
    }

    public function test_online_and_cash_on_delivery_are_offered_when_fapshi_is_configured(): void
    {
        config(['services.fapshi.api_user' => 'user-x', 'services.fapshi.api_key' => 'FAK_x']);
        $this->app->forgetInstance(\App\Services\Fapshi\FapshiService::class);
        $this->app->forgetInstance(\App\Services\Payment\PaymentManager::class);

        $text = $this->instructions();

        $this->assertStringContainsString('Mobile Money (Orange Money ou MTN Mobile Money)', $text);
        $this->assertStringContainsString('Paiement à la livraison (espèces)', $text);
        $this->assertStringContainsString('Ne demande jamais de code secret', $text);
    }

    public function test_refresh_job_pushes_changed_instructions_only(): void
    {
        Http::fake(['botisimo.test/v1/bots/bot-1' => Http::response(['ok' => true])]);

        RefreshAssistantInstructions::dispatchSync($this->bot->id);

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && str_contains($r['ai_instructions'], 'Chez Awa')
            && $r['ai_max_tokens'] === config('botisimo.ai_max_tokens'));
        $this->assertSame($this->instructions(), $this->bot->fresh()->ai_instructions);

        RefreshAssistantInstructions::dispatchSync($this->bot->id);

        Http::assertSentCount(1);
    }

    public function test_editing_the_shop_refreshes_the_assistant(): void
    {
        Bus::fake([RefreshAssistantInstructions::class]);

        $this->shop->update(['description' => 'Pagnes et wax de qualité']);

        Bus::assertDispatched(RefreshAssistantInstructions::class, fn ($job) => $job->shopBotId === $this->bot->id);
    }
}
