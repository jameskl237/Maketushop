<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceImagesTest extends TestCase
{
    use RefreshDatabase;

    private User $supplier;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->supplier = User::factory()->create(['role' => User::ROLE_SUPPLIER]);
        $this->shop = Shop::create([
            'name' => 'Studio Test',
            'description' => 'desc',
            'city' => 'Douala',
            'district' => 'Akwa',
            'phone' => '690000000',
            'user_id' => $this->supplier->id,
        ]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'shop_id' => $this->shop->id,
            'title' => 'Création de logo',
            'description' => 'Logo pro',
            'long_description' => 'Détails',
            'quote_only' => 0,
            'price' => 25000,
            'city' => 'Douala',
            'is_active' => 1,
        ];
    }

    private function createService(int $images = 2, ?int $principalIndex = null): Service
    {
        $files = [];
        for ($i = 0; $i < $images; $i++) {
            $files[] = UploadedFile::fake()->image("photo{$i}.jpg");
        }

        $this->actingAs($this->supplier)
            ->post(route('backoffice.supplier.services.store'), $this->payload([
                'medias' => $files,
                'principal_new_index' => $principalIndex,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('backoffice.supplier.services.index'));

        return Service::latest('id')->firstOrFail();
    }

    public function test_service_is_created_with_several_images_and_chosen_principal(): void
    {
        $service = $this->createService(3, principalIndex: 1);

        $medias = $service->medias()->orderBy('id')->get();
        $this->assertCount(3, $medias);
        $this->assertSame([false, true, false], $medias->pluck('is_principal')->map(fn ($v) => (bool) $v)->all());
        $medias->each(fn ($m) => Storage::disk('public')->assertExists($m->url));
    }

    public function test_first_image_is_principal_by_default(): void
    {
        $service = $this->createService(2);

        $this->assertTrue((bool) $service->medias()->orderBy('id')->first()->is_principal);
        $this->assertSame(1, $service->medias()->where('is_principal', true)->count());
    }

    public function test_non_image_file_is_rejected(): void
    {
        $this->actingAs($this->supplier)
            ->post(route('backoffice.supplier.services.store'), $this->payload([
                'medias' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')],
            ]))
            ->assertSessionHasErrors('medias.0');

        $this->assertSame(0, Service::count());
    }

    public function test_update_adds_removes_images_and_changes_principal(): void
    {
        $service = $this->createService(2);
        [$first, $second] = $service->medias()->orderBy('id')->get()->all();

        $this->actingAs($this->supplier)
            ->post(route('backoffice.supplier.services.update', $service), $this->payload([
                '_method' => 'put',
                'medias' => [UploadedFile::fake()->image('new.png')],
                'removed_media_ids' => [$first->id],
                'principal_new_index' => 0,
            ]))
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($first->url);
        $this->assertDatabaseMissing('medias', ['id' => $first->id]);

        $medias = $service->medias()->orderBy('id')->get();
        $this->assertCount(2, $medias);
        $this->assertFalse((bool) $medias->firstWhere('id', $second->id)->is_principal);
        $this->assertTrue((bool) $medias->last()->is_principal);
    }

    public function test_removing_the_principal_image_promotes_another_one(): void
    {
        $service = $this->createService(2);
        [$first, $second] = $service->medias()->orderBy('id')->get()->all();

        $this->actingAs($this->supplier)
            ->post(route('backoffice.supplier.services.update', $service), $this->payload([
                '_method' => 'put',
                'removed_media_ids' => [$first->id],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertTrue((bool) $second->fresh()->is_principal);
    }

    public function test_cannot_touch_images_of_another_service(): void
    {
        $service = $this->createService(1);
        $other = $this->createService(1);
        $foreign = $other->medias()->first();

        $this->actingAs($this->supplier)
            ->post(route('backoffice.supplier.services.update', $service), $this->payload([
                '_method' => 'put',
                'removed_media_ids' => [$foreign->id],
                'principal_media_id' => $foreign->id,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('medias', ['id' => $foreign->id, 'service_id' => $other->id, 'is_principal' => true]);
    }

    public function test_image_limit_counts_existing_images(): void
    {
        $service = $this->createService(9);

        $this->actingAs($this->supplier)
            ->post(route('backoffice.supplier.services.update', $service), $this->payload([
                '_method' => 'put',
                'medias' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            ]))
            ->assertSessionHasErrors('medias');

        $this->assertSame(9, $service->medias()->count());
    }

    public function test_deleting_service_deletes_its_image_files(): void
    {
        $service = $this->createService(2);
        $paths = $service->medias()->pluck('url')->all();

        $this->actingAs($this->supplier)
            ->delete(route('backoffice.supplier.services.destroy', $service))
            ->assertRedirect();

        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
        $this->assertDatabaseCount('medias', 0);
    }

    public function test_service_page_lists_principal_image_first(): void
    {
        $service = $this->createService(3, principalIndex: 2);
        $principal = $service->medias()->where('is_principal', true)->first();

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Services/Show')
                ->has('service.images', 3)
                ->where('service.images.0.id', $principal->id)
                ->where('service.main_image', $principal->full_url)
            );
    }

    public function test_supplier_index_exposes_descriptions_and_images_for_editing(): void
    {
        $this->createService(2);

        $this->actingAs($this->supplier)
            ->get(route('backoffice.supplier.services.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('services.0.description', 'Logo pro')
                ->where('services.0.long_description', 'Détails')
                ->has('services.0.medias', 2)
                ->has('services.0.medias.0.full_url')
            );
    }
}
