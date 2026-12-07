<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function shops(Request $request): Response
    {
        $shops = Shop::query()
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('district', 'like', "%{$search}%");
                });
            })
            ->withCount('products')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Shops/Index', [
            'shops' => $shops,
            'filters' => [
                'search' => (string) $request->input('search', ''),
            ],
        ]);
    }

    public function cart(): Response
    {
        return Inertia::render('Cart/Index');
    }

    public function cartMetadata(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'exists:products,id'],
        ]);

        $products = Product::query()
            ->whereIn('id', $validated['ids'])
            ->with([
                'shop:id,name,logo,phone,user_id',
                'shop.user:id,phone',
            ])
            ->get(['id', 'name', 'price', 'shop_id']);

        $metadata = $products->mapWithKeys(function (Product $product) {
            return [
                $product->id => [
                    // Prix faisant foi : une ligne de panier périmée ou incomplète
                    // est réalignée sur la base plutôt que sur le localStorage.
                    'name' => $product->name,
                    'price' => (float) $product->price,
                    'shop' => [
                        'id' => $product->shop?->id,
                        'name' => $product->shop?->name ?? 'Boutique inconnue',
                        'logo' => $product->shop?->logo_url,
                        'owner_phone' => $product->shop?->phone ?: $product->shop?->user?->phone,
                    ],
                ],
            ];
        });

        return response()->json([
            'metadata' => $metadata,
        ]);
    }

    public function index(Request $request): Response
    {
        $query = Product::query()
            ->with([
                'category:id,name,slug',
                'shop' => fn ($q) => $q->select(['id', 'name', 'city', 'phone', 'logo', 'user_id'])->withRatingStats(),
                'shop.user:id,phone',
                'medias:id,product_id,url,type,is_principal',
            ])
            ->withCount('orders as sold_count')
            ->withAvg('ratings as average_rating', 'score')
            ->withCount('ratings as ratings_count');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('long_description', 'like', "%{$search}%")
                    ->orWhereHas('category', function ($categoryQuery) use ($search): void {
                        $categoryQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $categories = array_filter((array) $request->input('categories', []));
        if (!empty($categories)) {
            $query->whereIn('category_id', $categories);
        }

        $locations = array_filter((array) $request->input('locations', []));
        if (!empty($locations)) {
            $query->whereHas('shop', function ($shopQuery) use ($locations): void {
                $shopQuery->whereIn('city', $locations);
            });
        }

        if ($request->filled('price_min')) {
            $query->whereRaw('CAST(price AS DECIMAL(10,2)) >= ?', [(float) $request->input('price_min')]);
        }

        if ($request->filled('price_max')) {
            $query->whereRaw('CAST(price AS DECIMAL(10,2)) <= ?', [(float) $request->input('price_max')]);
        }

        if ($request->boolean('in_stock')) {
            $query->where('in_stock', true)
                ->where('quantity', '>', 0);
        }

        switch ($request->input('sort', 'newest')) {
            case 'price_asc':
                $query->orderByRaw('CAST(price AS DECIMAL(10,2)) ASC');
                break;
            case 'price_desc':
                $query->orderByRaw('CAST(price AS DECIMAL(10,2)) DESC');
                break;
            case 'popular':
                $query->orderByDesc('sold_count');
                break;
            default:
                $query->latest();
                break;
        }

        // 20 = multiple de 4 et 5 colonnes : grille pleine sur desktop.
        $products = $query
            ->paginate(20)
            ->through(fn (Product $product) => $this->transformProduct($product))
            ->withQueryString();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'categories' => $categories,
                'locations' => $locations,
                'price_min' => $request->input('price_min'),
                'price_max' => $request->input('price_max'),
                'in_stock' => $request->boolean('in_stock'),
                'sort' => (string) $request->input('sort', 'newest'),
            ],
            'availableCategories' => Category::query()
                ->withCount('products')
                ->orderBy('name')
                ->get(['id', 'name', 'slug']),
            'availableLocations' => Shop::query()
                ->select('city')
                ->whereNotNull('city')
                ->distinct()
                ->orderBy('city')
                ->pluck('city'),
        ]);
    }

    public function shopShow(Request $request, Shop $shop): Response
    {
        $shop->loadCount('products')
            ->loadAvg('ratings as average_rating', 'score')
            ->loadCount('ratings as ratings_count');

        $query = Product::query()
            ->where('shop_id', $shop->id)
            ->with([
                'category:id,name,slug',
                'shop' => fn ($q) => $q->select(['id', 'name', 'city', 'phone', 'logo', 'user_id'])->withRatingStats(),
                'shop.user:id,phone',
                'medias:id,product_id,url,type,is_principal',
            ])
            ->withCount('orders as sold_count')
            ->withRatingStats();

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('long_description', 'like', "%{$search}%");
            });
        }

        $categories = array_filter((array) $request->input('categories', []));
        if (!empty($categories)) {
            $query->whereIn('category_id', $categories);
        }

        if ($request->filled('price_min')) {
            $query->whereRaw('CAST(price AS DECIMAL(10,2)) >= ?', [(float) $request->input('price_min')]);
        }

        if ($request->filled('price_max')) {
            $query->whereRaw('CAST(price AS DECIMAL(10,2)) <= ?', [(float) $request->input('price_max')]);
        }

        if ($request->boolean('in_stock')) {
            $query->where('in_stock', true)->where('quantity', '>', 0);
        }

        $products = $query
            ->latest()
            ->paginate(15)
            ->through(fn (Product $product) => $this->transformProduct($product))
            ->withQueryString();

        $availableCategories = Category::query()
            ->whereHas('products', function ($categoryProductsQuery) use ($shop): void {
                $categoryProductsQuery->where('shop_id', $shop->id);
            })
            ->withCount([
                'products as products_count' => function ($categoryProductsCountQuery) use ($shop): void {
                    $categoryProductsCountQuery->where('shop_id', $shop->id);
                },
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        // Services actifs de la boutique (séparés des produits)
        $services = \App\Models\Service::query()
            ->where('shop_id', $shop->id)
            ->where('is_active', true)
            ->with([
                'category:id,name,slug',
                'shop' => fn ($q) => $q->select(['id', 'name', 'city', 'phone', 'logo', 'user_id'])->withRatingStats(),
                'shop.user:id,phone',
                'medias:id,service_id,url,type,is_principal',
            ])
            ->withAvg('ratings as average_rating', 'score')
            ->withCount('ratings as ratings_count')
            ->latest()
            ->get()
            ->map(fn ($service) => $this->transformShopService($service))
            ->values();

        $userRating = $request->user()
            ? (int) ($shop->ratings()->where('user_id', $request->user()->id)->value('score') ?? 0) ?: null
            : null;

        $shopReviews = $shop->ratings()
            ->with('user:id,name')
            ->latest()
            ->get()
            ->map(fn ($rating) => [
                'id' => $rating->id,
                'score' => (int) $rating->score,
                'comment' => $rating->comment,
                'author' => $rating->user?->name ?? 'Client',
                'created_at' => optional($rating->created_at)->toDateString(),
            ])
            ->values();

        return Inertia::render('Shops/Show', [
            'shop' => [
                'id' => $shop->id,
                'name' => $shop->name,
                'description' => $shop->description,
                'city' => $shop->city,
                'district' => $shop->district,
                'logo' => $shop->logo_url,
                'banner_image' => $shop->banner_url,
                'tagline' => $shop->description ? Str::limit($shop->description, 80) : null,
                'verified' => true,
                'products_count' => (int) $shop->products_count,
                'services_count' => $services->count(),
                'rating' => $shop->average_rating,
                'reviews_count' => $shop->ratings_count,
                'user_rating' => $userRating,
                'reviews' => $shopReviews,
                'response_time' => '< 1h',
                'phone' => $shop->phone,
            ],
            'products' => $products,
            'services' => $services,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'categories' => $categories,
                'price_min' => $request->input('price_min'),
                'price_max' => $request->input('price_max'),
                'in_stock' => $request->boolean('in_stock'),
            ],
            'availableCategories' => $availableCategories,
        ]);
    }

    /**
     * Transformation légère d'un service pour l'affichage en ServiceCard
     * sur la page boutique.
     */
    private function transformShopService(\App\Models\Service $service): array
    {
        $images = $service->medias
            ->where('type', 'image')
            ->values()
            ->map(fn ($media) => [
                'id' => $media->id,
                'url' => $media->full_url ?? null,
                'is_main' => (bool) $media->is_principal,
            ])
            ->values();

        $mainImage = optional($images->firstWhere('is_main', true))['url']
            ?? optional($images->first())['url'];

        $quoteOnly = (bool) $service->quote_only || $service->price === null;

        return [
            'id' => $service->id,
            'name' => $service->title,
            'current_price' => $quoteOnly ? null : (float) $service->price,
            'quote_only' => $quoteOnly,
            'average_rating' => $service->average_rating,
            'ratings_count' => $service->ratings_count,
            'city' => $service->city,
            'is_new' => optional($service->created_at)->gt(now()->subDays(14)) ?? false,
            'category' => $service->category ? ['id' => $service->category->id, 'name' => $service->category->name] : null,
            'shop' => $service->shop ? [
                'id' => $service->shop->id,
                'name' => $service->shop->name,
                'owner_phone' => $service->shop->phone ?: $service->shop?->user?->phone,
            ] : null,
            'main_image' => $mainImage,
            'images' => $images,
        ];
    }

    public function show(Request $request, Product $product): Response
    {
        $product->load([
            'category:id,name,slug',
            'shop' => fn ($q) => $q->select(['id', 'name', 'city', 'phone', 'logo', 'user_id'])->withRatingStats(),
            'shop.user:id,name,phone',
            'medias:id,product_id,url,type,is_principal',
            'ratings' => fn ($q) => $q->with('user:id,name')->latest(),
        ])
            ->loadCount('orders as sold_count')
            ->loadAvg('ratings as average_rating', 'score')
            ->loadCount('ratings as ratings_count');

        $relatedProducts = Product::query()
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->with([
                'category:id,name,slug',
                'shop' => fn ($q) => $q->select(['id', 'name', 'city', 'phone', 'logo', 'user_id'])->withRatingStats(),
                'shop.user:id,phone',
                'medias:id,product_id,url,type,is_principal',
            ])
            ->withCount('orders as sold_count')
            ->withRatingStats()
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Product $related) => $this->transformProduct($related))
            ->values();

        $payload = $this->transformProduct($product, true);
        $payload['reviews'] = $this->mapReviews($product->ratings);
        $payload['user_rating'] = $this->userRatingFor($request, $product);

        return Inertia::render('Products/Show', [
            'product' => $payload,
            'relatedProducts' => $relatedProducts,
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Rating>  $ratings
     * @return array<int, array<string, mixed>>
     */
    private function mapReviews($ratings): array
    {
        return $ratings
            ->map(fn ($rating) => [
                'id' => $rating->id,
                'score' => (int) $rating->score,
                'comment' => $rating->comment,
                'author' => $rating->user?->name ?? 'Client',
                'created_at' => optional($rating->created_at)->toDateString(),
            ])
            ->values()
            ->all();
    }

    private function userRatingFor(Request $request, Product $product): ?int
    {
        $userId = $request->user()?->id;
        if (! $userId) {
            return null;
        }

        $rating = $product->ratings->firstWhere('user_id', $userId);

        return $rating ? (int) $rating->score : null;
    }

    public function buy(Product $product): Response
    {
        $product->load([
            'category:id,name,slug',
            'shop' => fn ($q) => $q->select(['id', 'name', 'city', 'phone', 'logo', 'user_id'])->withRatingStats(),
            'shop.user:id,name,phone',
            'medias:id,product_id,url,type,is_principal',
        ])->loadCount('orders as sold_count')
            ->loadAvg('ratings as average_rating', 'score')
            ->loadCount('ratings as ratings_count');

        return Inertia::render('Products/Buy', [
            'product' => $this->transformProduct($product, true),
        ]);
    }

    public function paymentUnavailable(): Response
    {
        return Inertia::render('Payments/Unavailable');
    }

    private function transformProduct(Product $product, bool $withDetails = false): array
    {
        $images = $product->medias
            ->where('type', 'image')
            ->values()
            ->map(fn ($media) => [
                'id' => $media->id,
                'url' => $media->full_url ?? null,
                'alt' => $product->name,
                'is_main' => (bool) $media->is_principal,
            ])
            ->values();

        $mainImage = optional($images->firstWhere('is_main', true))['url']
            ?? optional($images->first())['url'];

        $currentPrice = (float) $product->price;
        $originalPrice = $product->promotion_price ? (float) $product->promotion_price : null;
        $discountPercentage = null;

        if ($originalPrice && $originalPrice > $currentPrice && $originalPrice > 0) {
            $discountPercentage = (int) round((($originalPrice - $currentPrice) / $originalPrice) * 100);
        } else {
            $originalPrice = null;
        }

        $payload = [
            'id' => $product->id,
            'name' => $product->name,
            'subtitle' => Str::limit((string) $product->description, 80),
            'slug' => Str::slug($product->name).'-'.$product->id,
            'description' => $withDetails ? $product->long_description : null,
            'short_description' => $product->description,
            'current_price' => $currentPrice,
            'original_price' => $originalPrice,
            'discount_percentage' => $discountPercentage,
            'stock' => (int) $product->quantity,
            'sold_count' => (int) ($product->sold_count ?? 0),
            'is_new' => optional($product->created_at)->gt(now()->subDays(14)) ?? false,
            'is_favorite' => false,
            'average_rating' => $product->average_rating,
            'ratings_count' => $product->ratings_count,
            'delivery_time' => '24-72h',
            'delivery_cost' => 1000,
            'free_delivery_threshold' => 10000,
            'category' => $product->category ? [
                'id' => $product->category->id,
                'name' => $product->category->name,
                'slug' => $product->category->slug,
            ] : null,
            'shop' => $product->shop ? [
                'id' => $product->shop->id,
                'name' => $product->shop->name,
                'logo' => $product->shop->logo_url,
                'rating' => $product->shop->average_rating,
                'ratings_count' => $product->shop->ratings_count,
                'city' => $product->shop->city,
                'owner_name' => $withDetails ? $product->shop?->user?->name : null,
                'owner_phone' => $product->shop->phone ?: $product->shop?->user?->phone,
            ] : null,
            'images' => $images,
            'main_image' => $mainImage,
            'variants' => [],
            'specifications' => [
                'Origine' => $product->origin === 'imported' ? 'Importe' : 'Local',
                'Reference' => $product->code,
                'Disponibilite' => $product->in_stock ? 'En stock' : 'Rupture',
            ],
            'quick_features' => [
                ['icon' => 'ShieldCheck', 'label' => 'Qualite verifiee'],
                ['icon' => 'Truck', 'label' => 'Livraison rapide'],
                ['icon' => 'Store', 'label' => 'Vendeur local'],
            ],
            'reviews' => [],
        ];

        if (!$withDetails) {
            unset($payload['description'], $payload['specifications'], $payload['quick_features'], $payload['reviews']);
        }

        return $payload;
    }
}

