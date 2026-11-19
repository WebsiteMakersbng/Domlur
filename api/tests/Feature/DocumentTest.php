<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\TenantProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class DocumentTest extends ApiTestCase
{
    public function test_pm_can_upload_and_list_documents_on_their_own_listing(): void
    {
        Storage::fake('local');
        $pm = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($pm);

        $response = $this->actingAs($pm)->postJson("/api/v1/listings/{$listing->id}/documents", [
            'file' => UploadedFile::fake()->create('title-deed.pdf', 100),
            'category' => 'property_document',
        ]);

        $response->assertCreated();
        $documentId = $response->json('data.id');

        $list = $this->actingAs($pm)->getJson("/api/v1/listings/{$listing->id}/documents");
        $list->assertOk()->assertJsonCount(1, 'data');

        $download = $this->actingAs($pm)->getJson("/api/v1/documents/{$documentId}");
        $download->assertOk();
    }

    public function test_a_different_pm_cannot_upload_or_view_documents_on_someone_elses_listing(): void
    {
        Storage::fake('local');
        $owner = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->actingAs($strangerPm)->postJson("/api/v1/listings/{$listing->id}/documents", [
            'file' => UploadedFile::fake()->create('doc.pdf', 100),
            'category' => 'property_document',
        ])->assertForbidden();

        $this->actingAs($strangerPm)->getJson("/api/v1/listings/{$listing->id}/documents")->assertForbidden();
    }

    public function test_pm_can_upload_a_lease_document_and_the_tenant_can_view_but_not_delete_it(): void
    {
        Storage::fake('local');
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);
        $tenantProfile = TenantProfile::create(['user_id' => $tenant->id]);
        $lease = Lease::create([
            'tenant_profile_id' => $tenantProfile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
        ]);

        $upload = $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/documents", [
            'file' => UploadedFile::fake()->create('agreement.pdf', 100),
            'category' => 'lease_agreement',
        ]);
        $upload->assertCreated();
        $documentId = $upload->json('data.id');

        $this->actingAs($tenant)->getJson("/api/v1/leases/{$lease->id}/documents")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($tenant)->getJson("/api/v1/documents/{$documentId}")->assertOk();
        $this->actingAs($tenant)->deleteJson("/api/v1/documents/{$documentId}")->assertForbidden();
    }
}
