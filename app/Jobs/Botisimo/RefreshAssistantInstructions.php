<?php

namespace App\Jobs\Botisimo;

use App\Models\ShopBot;
use App\Services\Botisimo\AssistantInstructions;
use App\Services\Botisimo\BotisimoClient;
use App\Services\Botisimo\Exceptions\BotisimoException;
use App\Services\Botisimo\Exceptions\BotisimoRateLimitException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;

/**
 * Régénère les ai_instructions d'un bot et les renvoie à Botisimo si elles ont
 * changé : informations de la boutique modifiées, moyens de paiement activés ou
 * coupés sur la plateforme, nouvelle version du modèle d'instructions.
 */
class RefreshAssistantInstructions implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public int $maxExceptions = 3;

    public function __construct(public int $shopBotId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->shopBotId;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(12);
    }

    public function middleware(): array
    {
        return [new RateLimited('botisimo-background')];
    }

    public function handle(AssistantInstructions $instructions, BotisimoClient $client): void
    {
        $bot = ShopBot::with('shop')->find($this->shopBotId);

        if ($bot === null || $bot->shop === null || ! $bot->isProvisioned()) {
            return;
        }

        $text = $instructions->for($bot);

        if ($text === $bot->ai_instructions) {
            return;
        }

        try {
            $client->updateBot($bot->botisimo_bot_id, [
                'ai_instructions' => $text,
                'ai_max_tokens' => (int) config('botisimo.ai_max_tokens'),
            ]);
        } catch (BotisimoRateLimitException $e) {
            $this->release($e->retryAfter);

            return;
        } catch (BotisimoException $e) {
            Log::warning('Mise à jour des instructions Botisimo échouée', ['shop_bot_id' => $bot->id, 'status' => $e->status]);

            return;
        }

        $bot->forceFill(['ai_instructions' => $text])->save();
    }
}
