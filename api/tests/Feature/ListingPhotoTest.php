<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ListingPhotoTest extends ApiTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jT1sAAAAASUVORK5CYII=';

    public function test_uploaded_photo_uses_the_api_origin_and_serves_the_original_image(): void
    {
        Storage::fake('public');
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);
        $bytes = base64_decode(self::PNG);
        $file = UploadedFile::fake()->createWithContent('property.png', $bytes);

        $photo = $this->actingAs($owner, 'sanctum')
            ->post("/api/v1/listings/{$listing->id}/photos", ['photo' => $file])
            ->assertCreated()
            ->json('data');

        $origin = 'http://127.0.0.1:8024';
        $path = "/api/v1/listings/{$listing->id}/photos/{$photo['id']}";
        app('auth')->forgetGuards();
        $this->getJson("{$origin}/api/v1/listings/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.listing.photos.0', $origin.$path);
        $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_pending_media_and_admin_preview_follow_listing_permissions(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('listings/review.png', base64_decode(self::PNG));
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner, ['status' => 'pending']);
        $photo = $listing->photos()->create(['path' => 'listings/review.png', 'sort_order' => 0]);
        $listing->photos()->create(['path' => 'https://example.org/other.jpg', 'sort_order' => 1]);
        $path = "/api/v1/listings/{$listing->id}/photos/{$photo->id}";

        $this->get($path)->assertNotFound();
        $stranger = $this->makeUser(['property_manager']);
        $this->actingAs($stranger, 'sanctum')->get($path)->assertNotFound();
        $this->actingAs($owner, 'sanctum')->get($path)->assertOk()->assertHeader('Content-Type', 'image/png');

        $moderator = $this->makeUser(['moderator']);
        $this->actingAs($moderator, 'sanctum')->getJson('/api/v1/admin/listings?status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.photo_count', 2)
            ->assertJsonPath('data.0.photo_preview', url($path));
        $response = $this->get($path)->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->putJson("/api/v1/admin/listings/{$listing->id}/status", ['status' => 'approved'])->assertOk();
        app('auth')->forgetGuards();
        $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_photos_are_scoped_to_their_listing_and_external_urls_are_preserved(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);
        $other = $this->makeListing($owner);
        $external = 'https://example.org/photo.jpg?width=600';
        $photo = $other->photos()->create(['path' => $external, 'sort_order' => 0]);

        $this->get("/api/v1/listings/{$listing->id}/photos/{$photo->id}")->assertNotFound();
        $this->getJson("/api/v1/listings/{$other->id}")
            ->assertOk()
            ->assertJsonPath('data.listing.photos.0', $external);
    }
}
