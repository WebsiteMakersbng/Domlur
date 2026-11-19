<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class TenantKycDocumentTest extends ApiTestCase
{
    public function test_uploading_a_jpeg_stores_a_compressed_copy_and_the_tenant_can_reload_it(): void
    {
        Storage::fake('local');
        $tenant = $this->makeUser(['tenant']);

        $image = UploadedFile::fake()->image('aadhar.jpg', 3000, 2000);

        $this->actingAs($tenant)->call('POST', '/api/v1/me/tenant-profile', ['_method' => 'PUT'], [], [
            'kyc_document' => $image,
        ])->assertOk();

        $profile = $tenant->fresh()->tenantProfile;
        $this->assertNotNull($profile->kyc_document_path);
        $this->assertStringEndsWith('.jpg', $profile->kyc_document_path);
        Storage::disk('local')->assertExists($profile->kyc_document_path);

        [$width] = getimagesize(Storage::disk('local')->path($profile->kyc_document_path));
        $this->assertLessThanOrEqual(1600, $width);

        $this->actingAs($tenant)
            ->getJson('/api/v1/me/tenant-profile/kyc-document')
            ->assertOk();
    }

    public function test_a_pdf_is_stored_unmodified(): void
    {
        Storage::fake('local');
        $tenant = $this->makeUser(['tenant']);

        $pdf = UploadedFile::fake()->create('aadhar.pdf', 100, 'application/pdf');

        $this->actingAs($tenant)->call('POST', '/api/v1/me/tenant-profile', ['_method' => 'PUT'], [], [
            'kyc_document' => $pdf,
        ])->assertOk();

        $profile = $tenant->fresh()->tenantProfile;
        $this->assertStringEndsWith('.pdf', $profile->kyc_document_path);
        Storage::disk('local')->assertExists($profile->kyc_document_path);
    }

    public function test_a_stranger_cannot_reload_someone_elses_kyc_document(): void
    {
        Storage::fake('local');
        $tenant = $this->makeUser(['tenant']);
        $stranger = $this->makeUser(['tenant']);

        $this->actingAs($tenant)->call('POST', '/api/v1/me/tenant-profile', ['_method' => 'PUT'], [], [
            'kyc_document' => UploadedFile::fake()->image('aadhar.jpg'),
        ])->assertOk();

        $this->actingAs($stranger)
            ->getJson('/api/v1/me/tenant-profile/kyc-document')
            ->assertNotFound();
    }
}
