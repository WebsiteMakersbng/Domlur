<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Marketplace\EnquiryController;
use App\Models\AuditLog;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\MarketplaceEnquiry;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;

/** "Book site visit" and "Make an offer" on a marketplace listing, the business's Enquiries inbox, and the locked owner card. */
class MarketplaceEnquiryTest extends ApiTestCase
{
    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
    }

    private function listing(array $over = [], bool $paid = true, ?Vendor $vendor = null): CatalogListing
    {
        static $n = 0;
        $n++;
        if (! $vendor) {
            $owner = $this->makeUser(['user'], ['name' => "Owner $n"]);
            $vendor = Vendor::create([
                'name' => "Fictional Stays $n", 'slug' => "fictional-stays-$n-".uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
                'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => 'verified',
            ]);
            $vendor->members()->attach($owner->id, ['role' => 'owner']);
            $vendor->contact()->create(['phone' => '9811122233', 'email' => 'private@stays.example', 'consent_at' => now()]);
            if ($paid) {
                VendorEntitlement::create(['vendor_id' => $vendor->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);
            }
        }

        return CatalogListing::create($over + [
            'vendor_id' => $vendor->id, 'category_id' => $vendor->category_id, 'city_id' => $vendor->city_id, 'locality_id' => $vendor->locality_id,
            'title' => "Sunny room $n", 'slug' => "sunny-room-$n-".uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single', 'monthly_rent' => 12000],
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    private function owner(CatalogListing $l): User
    {
        return $l->vendor->members()->first();
    }

    private function day(int $offset): string
    {
        return now(EnquiryController::TIMEZONE)->addDays($offset)->toDateString();
    }

    private function visit(array $over = []): array
    {
        return $over + ['kind' => 'visit', 'preferred_date' => $this->day(3), 'time_slot' => 'morning', 'note' => 'Is parking available?'];
    }

    private function offer(array $over = []): array
    {
        return $over + ['kind' => 'offer', 'offer_amount' => 11000];
    }

    private function apply(array $over = []): array
    {
        return $over + ['kind' => 'apply', 'experience' => '1-3 years', 'availability' => 'Immediate', 'note' => 'Experienced in front-desk coordination.'];
    }

    private function jobListing(array $over = []): CatalogListing
    {
        static $n = 0;
        $n++;
        $owner = $this->makeUser(['user'], ['name' => "Employer $n"]);
        $jobs = CatalogCategory::where('slug', 'jobs')->firstOrFail();
        $vendor = Vendor::create([
            'name' => "Hiring Co $n", 'slug' => "hiring-co-$n-".uniqid(), 'category_id' => $jobs->id,
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'Local employer', 'status' => 'verified',
        ]);
        $vendor->members()->attach($owner->id, ['role' => 'owner']);
        $vendor->contact()->create(['phone' => '9822233344', 'email' => 'hr@employer.example', 'consent_at' => now()]);
        VendorEntitlement::create(['vendor_id' => $vendor->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);

        return CatalogListing::create($over + [
            'vendor_id' => $vendor->id, 'category_id' => $jobs->id, 'city_id' => $vendor->city_id, 'locality_id' => $vendor->locality_id,
            'title' => "Office assistant $n", 'slug' => "office-assistant-$n-".uniqid(), 'summary' => 'Front desk role',
            'attributes' => ['job_type' => 'Full-time', 'role' => 'Office & admin', 'company_name' => 'Domlur Clinic', 'monthly_salary' => 18000],
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    private function send(?User $user, CatalogListing $l, array $body)
    {
        $req = $user ? $this->actingAs($user) : $this;

        return $req->postJson("/api/v1/marketplace/listings/{$l->slug}/enquiries", $body);
    }

    private function inbox(User $user, Vendor $v, string $query = '')
    {
        return $this->actingAs($user)->getJson("/api/v1/vendor/businesses/{$v->id}/enquiries$query");
    }

    private function respond(User $user, Vendor $v, MarketplaceEnquiry $e, array $body)
    {
        return $this->actingAs($user)->postJson("/api/v1/vendor/businesses/{$v->id}/enquiries/{$e->id}/respond", $body);
    }

    // ---- creating ----------------------------------------------------------

    public function test_customer_books_a_site_visit_and_the_business_is_notified(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user'], ['name' => 'Asha Fictional']);

        $this->send($u, $l, $this->visit())->assertCreated()
            ->assertJsonPath('data.kind', 'visit')->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.time_slot', 'morning')->assertJsonPath('data.listing.slug', $l->slug);

        $this->assertDatabaseHas('marketplace_enquiries', ['listing_id' => $l->id, 'vendor_id' => $l->vendor_id, 'user_id' => $u->id, 'kind' => 'visit', 'status' => 'new', 'offer_amount' => null]);
        $this->assertSame(1, Notification::where('user_id', $this->owner($l)->id)->where('title', 'New site visit request')->count());
        $this->assertSame(0, Notification::where('user_id', $u->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.enquiry_created', 'user_id' => $u->id]);
    }

    public function test_customer_makes_an_offer_without_needing_a_pass(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);

        $this->send($u, $l, $this->offer(['note' => 'Can move in next month']))->assertCreated()
            ->assertJsonPath('data.kind', 'offer')->assertJsonPath('data.offer_amount', 11000)->assertJsonPath('data.preferred_date', null);

        $n = Notification::where('user_id', $this->owner($l)->id)->where('title', 'New offer')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('₹11,000', $n->message);
        // Creating a request never exchanges contact details.
        $this->assertStringNotContainsString('9811122233', $this->send($u, $this->listing(), $this->visit())->getContent());
    }

    public function test_signed_out_visitor_gets_401(): void
    {
        $l = $this->listing();
        $this->send(null, $l, $this->visit())->assertUnauthorized();
        $this->getJson('/api/v1/marketplace/enquiries')->assertUnauthorized();
        $this->assertSame(0, MarketplaceEnquiry::count());
    }

    public function test_flag_off_is_404(): void
    {
        $l = $this->listing();
        config(['marketplace.enabled' => false]);
        $this->send($this->makeUser(['user']), $l, $this->visit())->assertNotFound();
    }

    public function test_a_member_cannot_send_a_request_to_their_own_business(): void
    {
        $l = $this->listing();
        $this->send($this->owner($l), $l, $this->visit())->assertForbidden()->assertJsonPath('error.code', 'own_listing');
        $this->assertSame(0, MarketplaceEnquiry::count());
    }

    public function test_only_public_listings_take_requests(): void
    {
        $u = $this->makeUser(['user']);
        $this->send($u, $this->listing(['status' => 'draft']), $this->visit())->assertNotFound();
        $this->send($u, $this->listing(['status' => 'pending']), $this->visit())->assertNotFound();
        $this->send($u, $this->listing([], paid: false), $this->visit())->assertNotFound();
        $this->actingAs($u)->postJson('/api/v1/marketplace/listings/no-such-listing/enquiries', $this->visit())->assertNotFound();
        $this->assertSame(0, MarketplaceEnquiry::count());
    }

    public function test_one_open_request_of_each_kind_per_listing(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->send($u, $l, $this->visit())->assertCreated();
        $this->send($u, $l, $this->visit())->assertStatus(409)->assertJsonPath('error.code', 'enquiry_already_open')
            ->assertJsonPath('error.message', 'You already have an open visit request for this listing. The business will reply in your requests.');
        // A different kind, another person and another listing are all fine.
        $this->send($u, $l, $this->offer())->assertCreated();
        $this->send($u, $l, $this->offer())->assertStatus(409);
        $this->send($this->makeUser(['user']), $l, $this->visit())->assertCreated();
        $this->send($u, $this->listing(), $this->visit())->assertCreated();
        $this->assertSame(4, MarketplaceEnquiry::count());
    }

    public function test_a_declined_request_no_longer_blocks_a_new_one(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->send($u, $l, $this->visit())->assertCreated();
        $this->respond($this->owner($l), $l->vendor, MarketplaceEnquiry::first(), ['status' => 'declined'])->assertOk();
        $this->send($u, $l, $this->visit())->assertCreated();
    }

    public function test_visit_date_must_be_today_up_to_60_days_and_slot_known(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->send($u, $l, $this->visit(['preferred_date' => $this->day(-1)]))->assertStatus(422)->assertJsonValidationErrors('preferred_date', 'error.fields');
        $this->send($u, $l, $this->visit(['preferred_date' => $this->day(61)]))->assertStatus(422);
        $this->send($u, $l, $this->visit(['preferred_date' => 'next week']))->assertStatus(422);
        $this->send($u, $l, ['kind' => 'visit', 'time_slot' => 'morning'])->assertStatus(422);
        $this->send($u, $l, $this->visit(['time_slot' => 'midnight']))->assertStatus(422);
        $this->send($u, $l, $this->visit(['note' => str_repeat('a', 501)]))->assertStatus(422);
        $this->send($u, $l, ['kind' => 'chat'])->assertStatus(422);
        $this->assertSame(0, MarketplaceEnquiry::count());

        $this->send($u, $l, $this->visit(['preferred_date' => $this->day(0)]))->assertCreated();
        $this->send($u, $this->listing(), $this->visit(['preferred_date' => $this->day(60)]))->assertCreated();
    }

    public function test_offer_amount_must_be_a_positive_whole_number(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        foreach ([0, -5, 'abc', 12.5, null] as $bad) {
            $this->send($u, $l, ['kind' => 'offer', 'offer_amount' => $bad])->assertStatus(422);
        }
        $this->assertSame(0, MarketplaceEnquiry::count());
    }

    public function test_offer_on_a_listing_without_a_price_is_refused_but_a_visit_is_fine(): void
    {
        $l = $this->listing(['attributes' => ['sharing' => 'Single']]);
        $u = $this->makeUser(['user']);
        $this->send($u, $l, $this->offer())->assertStatus(422)->assertJsonPath('error.code', 'offer_unavailable');
        $free = $this->listing(['attributes' => ['sharing' => 'Single', 'monthly_rent' => 0]]);
        $this->send($u, $free, $this->offer())->assertStatus(422);
        $this->send($u, $l, $this->visit())->assertCreated();
    }

    public function test_notes_with_contact_details_are_refused(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        foreach (['Call me on 98765 43210', 'mail me at someone@example.test', 'see wa.me/123', 'https://example.test'] as $note) {
            $this->send($u, $l, $this->visit(['note' => $note]))->assertStatus(422)
                ->assertJsonPath('error.code', 'contact_details_not_allowed')
                ->assertJsonPath('error.message', "Please don't share phone numbers, emails or links here.");
        }
        $this->assertSame(0, MarketplaceEnquiry::count());
    }

    public function test_creating_requests_is_throttled_per_user(): void
    {
        $u = $this->makeUser(['user']);
        $l = $this->listing();
        for ($i = 0; $i < 10; $i++) {
            $this->assertNotSame(429, $this->send($u, $l, $this->visit())->status());
        }
        $this->send($u, $this->listing(), $this->visit())->assertStatus(429);
        // Someone else is not affected.
        $this->send($this->makeUser(['user']), $l, $this->visit())->assertCreated();
    }

    // ---- the customer's own list ----------------------------------------------

    public function test_customer_list_shows_only_their_own_requests_with_the_reply(): void
    {
        $l = $this->listing();
        $me = $this->makeUser(['user']);
        $other = $this->makeUser(['user']);
        $this->send($me, $l, $this->visit())->assertCreated();
        $this->send($other, $l, $this->offer())->assertCreated();
        $this->respond($this->owner($l), $l->vendor, MarketplaceEnquiry::where('user_id', $me->id)->first(), ['status' => 'accepted', 'reply' => 'See you at 10am'])->assertOk();

        $res = $this->actingAs($me)->getJson('/api/v1/marketplace/enquiries')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'accepted')->assertJsonPath('data.0.vendor_reply', 'See you at 10am')
            ->assertJsonPath('data.0.listing.title', $l->title)->assertJsonPath('data.0.listing.slug', $l->slug)
            ->assertJsonPath('data.0.listing.category_slug', 'pg-rentals');
        // The business stays anonymous here: its name and contact are behind the pass.
        $this->assertStringNotContainsString($l->vendor->name, $res->getContent());
        $this->assertStringNotContainsString('9811122233', $res->getContent());
    }

    // ---- the business inbox ---------------------------------------------------

    public function test_vendor_inbox_lists_only_its_own_requests_with_first_name_only(): void
    {
        $l = $this->listing();
        $theirs = $this->listing();
        $u = $this->makeUser(['user'], ['name' => 'Asha Fictional', 'email' => 'asha@customer.example', 'phone' => '9000011111']);
        $this->send($u, $l, $this->visit())->assertCreated();
        $this->send($u, $l, $this->offer())->assertCreated();
        $this->send($u, $theirs, $this->visit())->assertCreated();

        $res = $this->inbox($this->owner($l), $l->vendor)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kind', 'offer') // newest first
            ->assertJsonPath('data.0.customer', ['first_name' => 'Asha'])
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.new_count', 2);
        $body = $res->getContent();
        foreach (['asha@customer.example', '9000011111', 'Fictional', $theirs->title] as $hidden) {
            $this->assertStringNotContainsString($hidden, $body);
        }

        $this->respond($this->owner($l), $l->vendor, MarketplaceEnquiry::where('kind', 'visit')->where('listing_id', $l->id)->first(), ['status' => 'accepted'])->assertOk();
        $this->inbox($this->owner($l), $l->vendor, '?status=new')->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'offer')->assertJsonPath('meta.new_count', 1);
        $this->inbox($this->owner($l), $l->vendor, '?status=accepted')->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'visit');
        $this->inbox($this->owner($l), $l->vendor, '?status=bogus')->assertStatus(422);

        // Not a member: 404, like every other vendor route.
        $this->inbox($this->owner($theirs), $l->vendor)->assertNotFound();
        $this->inbox($u, $l->vendor)->assertNotFound();
    }

    public function test_respond_to_another_businesses_request_is_404(): void
    {
        $l = $this->listing();
        $theirs = $this->listing();
        $u = $this->makeUser(['user']);
        $this->send($u, $theirs, $this->visit())->assertCreated();
        $e = MarketplaceEnquiry::first();

        // Through my own business id with their request id, and through their business id: both 404.
        $this->respond($this->owner($l), $l->vendor, $e, ['status' => 'accepted'])->assertNotFound();
        $this->respond($this->owner($l), $theirs->vendor, $e, ['status' => 'accepted'])->assertNotFound();
        $this->assertSame('new', $e->fresh()->status);
    }

    public function test_respond_notifies_the_customer_and_is_audited(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->send($u, $l, $this->visit())->assertCreated();
        $this->send($u, $l, $this->offer())->assertCreated();
        [$visit, $offer] = [MarketplaceEnquiry::where('kind', 'visit')->first(), MarketplaceEnquiry::where('kind', 'offer')->first()];
        $owner = $this->owner($l);

        $this->respond($owner, $l->vendor, $visit, ['status' => 'accepted', 'reply' => 'Come by the front gate'])->assertOk()
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.vendor_reply', 'Come by the front gate');
        $this->respond($owner, $l->vendor, $offer, ['status' => 'declined'])->assertOk();

        $this->assertDatabaseHas('notifications', ['user_id' => $u->id, 'title' => 'Your visit request was accepted']);
        $this->assertDatabaseHas('notifications', ['user_id' => $u->id, 'title' => 'Your offer was declined']);
        $this->assertNotNull($visit->fresh()->responded_at);
        $this->assertSame(2, AuditLog::where('action', 'marketplace.enquiry_responded')->where('user_id', $owner->id)->count());

        // A finished request cannot be answered again; an accepted one can still be closed.
        $this->respond($owner, $l->vendor, $offer, ['status' => 'accepted'])->assertStatus(409);
        $this->respond($owner, $l->vendor, $visit, ['status' => 'closed'])->assertOk();
        $this->respond($owner, $l->vendor, $visit, ['status' => 'new'])->assertStatus(422);
    }

    public function test_vendor_reply_with_contact_details_is_refused(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->send($u, $l, $this->visit())->assertCreated();
        $e = MarketplaceEnquiry::first();

        $this->respond($this->owner($l), $l->vendor, $e, ['status' => 'accepted', 'reply' => 'Call 98111 22233'])->assertStatus(422)
            ->assertJsonPath('error.message', "Please don't share phone numbers, emails or links here.");
        $this->respond($this->owner($l), $l->vendor, $e, ['status' => 'accepted', 'reply' => str_repeat('a', 501)])->assertStatus(422);
        $this->assertSame('new', $e->fresh()->status);
        $this->assertSame(0, Notification::where('user_id', $u->id)->count());
    }

    // ---- the locked owner card ------------------------------------------------

    public function test_public_listing_payload_still_carries_no_owner_name_phone_or_email(): void
    {
        $l = $this->listing();
        $json = $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk()->getContent()
            .$this->getJson('/api/v1/marketplace/listings')->assertOk()->getContent();

        foreach ([$l->vendor->name, $this->owner($l)->name, $this->owner($l)->email, '9811122233', 'private@stays.example'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        foreach (['phone', 'email', 'owner', 'vendor', 'business', 'contact', 'whatsapp'] as $key) {
            $this->assertStringNotContainsStringIgnoringCase("\"$key\"", $json, "public payload must not expose '$key'");
        }
    }

    // ---- job applications ---------------------------------------------------

    public function test_candidate_applies_for_a_job_and_employer_responds(): void
    {
        $job = $this->jobListing();
        $candidate = $this->makeUser(['user'], ['name' => 'Kavya Candidate', 'email' => 'kavya@candidate.example', 'phone' => '9111122222']);

        $this->send($candidate, $job, $this->apply())->assertCreated()
            ->assertJsonPath('data.kind', 'apply')
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.experience', '1-3 years')
            ->assertJsonPath('data.availability', 'Immediate')
            ->assertJsonPath('data.listing.category_slug', 'jobs');

        $this->assertSame(1, Notification::where('user_id', $this->owner($job)->id)->where('title', 'New job application')->count());
        $this->assertSame(0, MarketplaceEnquiry::where('listing_id', $job->id)->where('kind', '!=', 'apply')->count());

        // Duplicate open application is blocked with 409.
        $this->send($candidate, $job, $this->apply())->assertStatus(409)->assertJsonPath('error.code', 'enquiry_already_open');

        // Employer inbox shows first name only, never email/phone, and reply notifies candidate.
        $inbox = $this->inbox($this->owner($job), $job->vendor)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'apply')
            ->assertJsonPath('data.0.experience', '1-3 years')
            ->assertJsonPath('data.0.availability', 'Immediate')
            ->assertJsonPath('data.0.customer', ['first_name' => 'Kavya']);
        $this->assertStringNotContainsString('kavya@candidate.example', $inbox->getContent());
        $this->assertStringNotContainsString('9111122222', $inbox->getContent());

        $enquiry = MarketplaceEnquiry::where('listing_id', $job->id)->firstOrFail();
        $this->respond($this->owner($job), $job->vendor, $enquiry, ['status' => 'accepted', 'reply' => 'Walk in on Saturday morning'])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $candidate->id, 'title' => 'Your job application was accepted']);
    }

    public function test_job_application_validates_fields_category_and_contact_leaks(): void
    {
        $job = $this->jobListing();
        $stay = $this->listing();
        $user = $this->makeUser(['user']);

        // Jobs reject visit/offer; non-jobs reject apply.
        $this->send($user, $job, $this->visit())->assertStatus(422)->assertJsonPath('error.code', 'enquiry_kind_invalid');
        $this->send($user, $job, $this->offer())->assertStatus(422)->assertJsonPath('error.code', 'enquiry_kind_invalid');
        $this->send($user, $stay, $this->apply())->assertStatus(422)->assertJsonPath('error.code', 'enquiry_kind_invalid');

        // Missing/invalid experience or availability rejected.
        $this->send($user, $job, ['kind' => 'apply', 'experience' => 'Bogus', 'availability' => 'Immediate'])->assertStatus(422);
        $this->send($user, $job, ['kind' => 'apply', 'experience' => 'Fresher'])->assertStatus(422);

        // Contact leak refused even on job applications.
        $this->send($user, $job, $this->apply(['note' => 'Call me on 9876543210']))->assertStatus(422)
            ->assertJsonPath('error.code', 'contact_details_not_allowed');
        $this->assertSame(0, MarketplaceEnquiry::count());

        // Public job payload never leaks HR phone/email/vendor keys.
        $json = $this->getJson("/api/v1/marketplace/listings/{$job->slug}")->assertOk()->getContent();
        foreach ([$job->vendor->name, '9822233344', 'hr@employer.example'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        foreach (['phone', 'email', 'owner', 'vendor', 'business', 'contact', 'whatsapp'] as $key) {
            $this->assertStringNotContainsStringIgnoringCase("\"$key\"", $json, "public payload must not expose '$key'");
        }
    }
}
