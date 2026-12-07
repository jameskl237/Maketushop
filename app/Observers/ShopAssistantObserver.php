<?php

namespace App\Observers;

use App\Jobs\Botisimo\RefreshAssistantInstructions;
use App\Models\Shop;
use App\Models\ShopBot;

/** Les instructions de l'assistant reprennent les infos de la boutique : elles suivent ses modifications. */
class ShopAssistantObserver
{
    private const WATCHED = ['name', 'description', 'city', 'district'];

    public function updated(Shop $shop): void
    {
        if (! $shop->wasChanged(self::WATCHED)) {
            return;
        }

        ShopBot::where('shop_id', $shop->id)
            ->whereNotNull('botisimo_bot_id')
            ->pluck('id')
            ->each(fn ($id) => RefreshAssistantInstructions::dispatch($id));
    }
}
