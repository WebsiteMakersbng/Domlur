<?php

namespace Tests\Feature;

use App\Models\CatalogBanner;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\MarketplaceOrder;
use App\Models\Vendor;
use App\Services\Marketplace\Billing\SandboxGateway;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Slice 5 — the whole vendor journey in one chain, using a real (sandbox) payment rather than a manual grant:
 * onboard → verified → checkout → signed payment → listing + banner submitted → admin approved → publicly visible.
 */
class MarketplaceVendorJourneyTest extends ApiTestCase
{
    private const SECRET = 'journey-webhook-secret';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_vendor_pays_then_listing_and_banner_go_through_admin_approval_and_become_public(): void
    {
        config(['marketplace.enabled' => true, 'marketplace.billing.webhook_secret' => self::SECRET, 'marketplace.billing.simulator' => false]);
        Storage::fake('local');
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $owner = $this->makeUser(['user']);
        $mod = $this->makeUser(['moderator']);

        // Onboard and get verified.
        $vendorId = $this->actingAs($owner)->postJson('/api/v1/vendor/businesses', [
            'name' => 'Journey Stays', 'category' => 'pg-rentals', 'locality_id' => $domlur->id,
            'description' => 'Friendly PG', 'phone' => '9822233344', 'email' => 'hello@journey.example', 'consent' => true,
        ])->assertCreated()->json('data.vendor.id');
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/$vendorId/submit")->assertOk();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/$vendorId/verify")->assertOk();

        // Unpaid: a draft can be saved but not submitted.
        $draftId = $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/$vendorId/listings", [
            'category' => 'pg-rentals', 'title' => 'Journey Stay', 'summary' => 'Near the flyover', 'attributes' => ['sharing' => 'Single'],
        ])->assertCreated()->json('data.id');
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/$vendorId/listings/$draftId/submit")->assertStatus(402)->assertJsonPath('error.code', 'no_active_plan');

        // Checkout and a signed payment event (what the provider would send).
        $orderUuid = $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/$vendorId/billing/orders")->assertSuccessful()->json('data.id');
        $order = MarketplaceOrder::where('uuid', $orderUuid)->firstOrFail();
        $body = json_encode(['id' => 'evt_vendor_journey', 'type' => 'payment.paid', 'created_at' => now()->timestamp,
            'data' => ['order_id' => $order->provider_order_id, 'payment_id' => 'pay_journey', 'amount' => $order->amount_paise, 'currency' => $order->currency]]);
        $this->call('POST', '/api/v1/marketplace/billing/webhooks/sandbox', [], [], [], ['HTTP_X_MARKETPLACE_SIGNATURE' => SandboxGateway::sign($body, self::SECRET),
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body)->assertOk();
        $this->assertSame('active', $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/$vendorId")->json('data.plan.state'));

        // Submit the listing; it is queued, not public.
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/$vendorId/listings/$draftId/submit")->assertOk();
        $listing = CatalogListing::findOrFail($draftId);
        $this->assertSame('pending', $listing->status);
        $this->getJson("/api/v1/marketplace/listings/{$listing->slug}")->assertNotFound();

        // Upload and submit a banner; also not public yet.
        $bannerId = $this->actingAs($owner)->post("/api/v1/vendor/businesses/$vendorId/banners", [
            'title' => 'Opening offer', 'alt_text' => 'Opening offer banner', 'target_url' => 'https://shop.example.com/offer',
            'starts_at' => now()->addMinutes(5)->toIso8601String(), 'ends_at' => now()->addDays(10)->toIso8601String(),
            'image' => UploadedFile::fake()->image('b.jpg', 970, 90),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/$vendorId/banners/$bannerId/submit")->assertOk();
        $this->assertCount(0, $this->getJson('/api/v1/marketplace/banners')->json('data'));

        // The owner cannot approve their own content; an independent moderator can.
        $this->actingAs($owner)->postJson("/api/v1/admin/marketplace/listings/{$listing->id}/approve")->assertForbidden();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$listing->id}/approve")->assertOk();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/$bannerId/approve")->assertOk();

        // Public: the listing is visible now; the banner appears once its scheduled start passes.
        $this->getJson("/api/v1/marketplace/listings/{$listing->slug}")->assertOk()->assertJsonPath('data.title', 'Journey Stay');
        $this->assertStringNotContainsString('9822233344', $this->getJson("/api/v1/marketplace/listings/{$listing->slug}")->getContent());
        Carbon::setTestNow(now()->addMinutes(10));
        $banners = $this->getJson('/api/v1/marketplace/banners')->assertOk()->json('data');
        $this->assertCount(1, $banners);
        $this->assertTrue($banners[0]['sponsored']);

        // The audit trail covers money and moderation.
        foreach (['marketplace.vendor_verified', 'marketplace.order_paid'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action]);
        }
        $this->assertSame('verified', Vendor::find($vendorId)->status);
        $this->assertSame('approved', CatalogBanner::find($bannerId)->status);
    }
}
