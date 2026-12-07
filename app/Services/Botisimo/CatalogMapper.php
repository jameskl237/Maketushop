<?php

namespace App\Services\Botisimo;

use App\Models\Product;
use App\Models\Service;
use App\Support\MediaUrl;
use Illuminate\Support\Str;

/** Traduit un produit ou un service Maketu Shop en entrée du catalogue Botisimo. */
class CatalogMapper
{
    public function map(Product|Service $model, bool $isAd): array
    {
        $isProduct = $model instanceof Product;
        $quoteOnly = ! $isProduct && ($model->quote_only || ! is_numeric($model->price));

        return array_filter([
            'name' => $isProduct ? $model->name : $model->title,
            'description' => $this->description($model, $isProduct, $quoteOnly),
            // `price` est le prix payé au checkout ; `promotion_price` est l'ancien prix barré.
            // Un service sur devis n'a pas de prix : en envoyer un ferait annoncer un faux tarif.
            'price' => ! $quoteOnly && is_numeric($model->price) ? (float) $model->price : null,
            'currency' => config('payments.currency', 'XAF'),
            'category' => $model->category?->name,
            'type' => $isProduct ? 'product' : 'service',
            'in_stock' => $isProduct ? ($model->in_stock && $model->quantity > 0) : true,
            'active' => $isProduct ? true : (bool) $model->is_active,
            'image_url' => $this->imageUrl($model),
            // Page où le client achète réellement (WhatsApp ou paiement sur la
            // plateforme) ; pour un service sur devis, la page de demande de devis.
            'payment_link' => MediaUrl::absolute(match (true) {
                $isProduct => route('products.buy', $model, false),
                $quoteOnly => route('services.show', $model, false),
                default => route('services.buy', $model, false),
            }),
            'is_ad' => $isAd,
        ], fn ($value) => $value !== null);
    }

    /** Faits utiles à l'IA (promo, stock, devis) placés avant la description libre. */
    private function description(Product|Service $model, bool $isProduct, bool $quoteOnly): ?string
    {
        $facts = [];
        $price = is_numeric($model->price) ? (float) $model->price : null;

        if ($isProduct) {
            $old = is_numeric($model->promotion_price) ? (float) $model->promotion_price : null;

            if ($price !== null && $old !== null && $old > $price) {
                $facts[] = sprintf('Promotion : -%d %% (ancien prix %s FCFA).', round(($old - $price) / $old * 100), number_format($old, 0, ',', ' '));
            }

            $quantity = (int) $model->quantity;
            $facts[] = $model->in_stock && $quantity > 0 ? "Quantité disponible : {$quantity}." : 'Rupture de stock.';
        } elseif ($quoteOnly) {
            $facts[] = 'Tarif sur devis : le client fait une demande de devis sur le lien de l\'article.';
        }

        if (! $isProduct && filled($model->city)) {
            $facts[] = "Ville : {$model->city}.";
        }

        $text = trim(implode(' ', $facts).' '.$this->plainText($model->long_description ?: $model->description));

        return $text === '' ? null : Str::limit($text, 2000);
    }

    private function plainText(?string $html): ?string
    {
        $text = Str::squish(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5));

        return $text === '' ? null : Str::limit($text, 2000);
    }

    private function imageUrl(Product|Service $model): ?string
    {
        $images = $model->medias->where('type', 'image');
        $image = $images->firstWhere('is_principal', true) ?? $images->first();

        return MediaUrl::absolute($image?->url);
    }
}
