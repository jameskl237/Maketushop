<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Rating;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Garde-fou contre les requêtes N+1 : le nombre de requêtes SQL d'une page de
 * liste ne doit pas dépendre du nombre d'articles affichés.
 */
class ListingQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private User $vendor;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->vendor = User::factory()->create(['role' => 'supplier', 'is_vendeur' => true]);
        $this->shop = Shop::factory()->create(['user_id' => $this->vendor->id]);
    }

    private function addProducts(int $count): void
    {
        $client = User::factory()->create();

        for ($i = 0; $i < $count; $i++) {
            $product = Product::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $this->vendor->id]);
            Rating::create(['user_id' => $client->id, 'rateable_type' => 'product', 'rateable_id' => $product->id, 'score' => 4]);
        }
    }

    private function queriesFor(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public static function urls(): array
    {
        return [['/products'], ['/'], ['/shops/{shop}']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('urls')]
    public function test_query_count_does_not_grow_with_the_number_of_products(string $url): void
    {
        $url = str_replace('{shop}', (string) $this->shop->id, $url);

        $this->addProducts(2);
        $few = $this->queriesFor($url);

        $this->addProducts(8);
        $many = $this->queriesFor($url);

        // Le premier appel peut remplir un cache (menu catégories) : jamais plus ensuite.
        $this->assertLessThanOrEqual($few, $many, "{$url} : {$few} requêtes avec 2 produits, {$many} avec 10.");
    }

    public function test_preloaded_rating_stats_are_used_without_extra_queries(): void
    {
        $this->addProducts(1);
        $product = Product::query()->withRatingStats()->first();

        DB::enableQueryLog();
        $this->assertSame(4.0, $product->average_rating);
        $this->assertSame(1, $product->ratings_count);
        $this->assertCount(0, DB::getQueryLog());
    }
}
