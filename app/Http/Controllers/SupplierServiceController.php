<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SupplierServiceController extends Controller
{
    public function index(): Response
    {
        $supplierId = request()->user()->id;

        $services = Service::query()
            ->where('user_id', $supplierId)
            ->with([
                'shop:id,name',
                'category:id,name',
                'medias' => fn ($query) => $query
                    ->where('type', 'image')
                    ->orderByDesc('is_principal')
                    ->orderBy('id')
                    ->select(['id', 'service_id', 'url', 'type', 'is_principal']),
            ])
            ->latest()
            ->get([
                'id', 'code', 'title', 'description', 'long_description', 'price', 'quote_only', 'is_active',
                'shop_id', 'category_id', 'city', 'created_at',
            ]);

        $shops = request()->user()->shops()->get(['id', 'name']);
        $categories = Category::query()->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Backoffice/Supplier/Services', [
            'services' => $services,
            'shops' => $shops,
            'categories' => $categories,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $shop = $this->resolveOwnedShop($request);

        $validated = $request->validate([
            'shop_id' => ['required', 'exists:shops,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'long_description' => ['nullable', 'string'],
            'quote_only' => ['required', 'boolean'],
            'price' => ['nullable', 'required_if:quote_only,false', 'numeric', 'min:0'],
            'city' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'category_id' => ['nullable', 'exists:categories,id'],
            ...self::mediaRules(),
            'principal_new_index' => ['nullable', 'integer', 'min:0'],
        ], self::mediaMessages());

        DB::transaction(function () use ($validated, $request, $shop): void {
            $service = Service::create([
                'code' => 'SVC-'.Str::upper(Str::random(8)),
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'long_description' => $validated['long_description'] ?? null,
                'quote_only' => $validated['quote_only'],
                'price' => $validated['quote_only'] ? null : (string) $validated['price'],
                'city' => $validated['city'] ?? $shop->city,
                'is_active' => $validated['is_active'],
                'category_id' => $validated['category_id'] ?? null,
                'user_id' => $request->user()->id,
                'shop_id' => $shop->id,
            ]);

            $this->syncMedias($service, $request);
        });

        return redirect()
            ->route('backoffice.supplier.services.index')
            ->with('success', 'Service créé avec succès.');
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $this->ensureOwnsService($service);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'long_description' => ['nullable', 'string'],
            'quote_only' => ['required', 'boolean'],
            'price' => ['nullable', 'required_if:quote_only,false', 'numeric', 'min:0'],
            'city' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'category_id' => ['nullable', 'exists:categories,id'],
            ...self::mediaRules(),
            'removed_media_ids' => ['nullable', 'array'],
            'removed_media_ids.*' => ['integer'],
            'principal_media_id' => ['nullable', 'integer'],
            'principal_new_index' => ['nullable', 'integer', 'min:0'],
        ], self::mediaMessages());

        $kept = $service->medias()
            ->where('type', 'image')
            ->whereNotIn('id', $validated['removed_media_ids'] ?? [])
            ->count();

        if ($kept + count($request->file('medias', [])) > self::MAX_IMAGES) {
            return back()->withErrors(['medias' => 'Un service peut avoir au maximum ' . self::MAX_IMAGES . ' images.']);
        }

        DB::transaction(function () use ($service, $validated, $request): void {
            $service->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'long_description' => $validated['long_description'] ?? null,
            'quote_only' => $validated['quote_only'],
            'price' => $validated['quote_only'] ? null : (string) $validated['price'],
            'city' => $validated['city'] ?? $service->city,
            'is_active' => $validated['is_active'],
            'category_id' => $validated['category_id'] ?? null,
            ]);

            $this->syncMedias($service, $request);
        });

        return redirect()
            ->route('backoffice.supplier.services.index')
            ->with('success', 'Service mis à jour.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        $this->ensureOwnsService($service);

        $paths = $service->medias()->pluck('url')->filter()->all();

        DB::transaction(function () use ($service): void {
            $service->medias()->delete();
            $service->delete();
        });

        $this->deleteFiles($paths);

        return redirect()
            ->route('backoffice.supplier.services.index')
            ->with('success', 'Service supprimé.');
    }

    public function quoteRequests(): Response
    {
        $supplierId = request()->user()->id;

        $requests = QuoteRequest::query()
            ->whereHas('service', function ($query) use ($supplierId): void {
                $query->where('user_id', $supplierId);
            })
            ->with(['service:id,title', 'user:id,name'])
            ->latest()
            ->get();

        return Inertia::render('Backoffice/Supplier/QuoteRequests', [
            'quoteRequests' => $requests,
        ]);
    }

    public function markQuoteHandled(QuoteRequest $quoteRequest): RedirectResponse
    {
        abort_unless(
            $quoteRequest->service?->user_id === request()->user()->id,
            403,
        );

        $quoteRequest->update(['status' => QuoteRequest::STATUS_HANDLED]);

        return back()->with('success', 'Demande marquée comme traitée.');
    }

    private const MAX_IMAGES = 10;

    private static function mediaRules(): array
    {
        return [
            'medias' => ['nullable', 'array', 'max:' . self::MAX_IMAGES],
            'medias.*' => ['image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240'],
        ];
    }

    private static function mediaMessages(): array
    {
        return [
            'medias.max' => 'Un service peut avoir au maximum ' . self::MAX_IMAGES . ' images.',
            'medias.*.image' => 'Chaque fichier doit être une image (JPG, PNG, WebP ou GIF).',
            'medias.*.mimes' => 'Chaque fichier doit être une image (JPG, PNG, WebP ou GIF).',
            'medias.*.max' => 'Chaque image doit peser au maximum 10 Mo.',
        ];
    }

    /**
     * Supprime les images retirées, ajoute les nouvelles et fixe l'image
     * principale (choisie parmi les existantes ou les nouvelles ; à défaut,
     * la première image restante).
     */
    private function syncMedias(Service $service, Request $request): void
    {
        $removedIds = array_map('intval', (array) $request->input('removed_media_ids', []));

        if ($removedIds) {
            $removed = $service->medias()->whereIn('id', $removedIds)->get();
            $paths = $removed->pluck('url')->filter()->all();
            $removed->each->delete();
            DB::afterCommit(fn () => $this->deleteFiles($paths));
        }

        $principalId = $request->filled('principal_media_id') ? (int) $request->input('principal_media_id') : null;
        $principalNewIndex = $request->filled('principal_new_index') ? (int) $request->input('principal_new_index') : null;

        foreach (array_values($request->file('medias', [])) as $index => $file) {
            $media = $service->medias()->create([
                'url' => $file->store('services', 'public'),
                'type' => 'image',
                'is_principal' => false,
            ]);

            if ($principalNewIndex === $index) {
                $principalId = $media->id;
            }
        }

        $images = $service->medias()->where('type', 'image')->orderByDesc('is_principal')->orderBy('id')->get();

        if ($images->isEmpty()) {
            return;
        }

        if ($principalId === null || !$images->contains('id', $principalId)) {
            $principalId = $images->first()->id;
        }

        foreach ($images as $image) {
            $shouldBePrincipal = $image->id === $principalId;

            if ((bool) $image->is_principal !== $shouldBePrincipal) {
                $image->update(['is_principal' => $shouldBePrincipal]);
            }
        }
    }

    private function deleteFiles(array $paths): void
    {
        $local = array_values(array_filter($paths, fn ($path) => !preg_match('#^https?://#', (string) $path)));

        if ($local) {
            Storage::disk('public')->delete($local);
        }
    }

    private function resolveOwnedShop(Request $request): Shop
    {
        $shop = Shop::findOrFail($request->input('shop_id'));
        abort_unless($shop->user_id === $request->user()->id, 403);

        return $shop;
    }

    private function ensureOwnsService(Service $service): void
    {
        abort_unless($service->user_id === request()->user()->id, 403);
    }
}
