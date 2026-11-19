<?php

namespace Tests\Feature;

use App\Models\PmApplication;

class AdminPmApplicationsTest extends ApiTestCase
{
    public function test_pending_list_includes_applicant_phone_for_verification(): void
    {
        $applicant = $this->makeUser(['user'], ['name' => 'Santhosh Programmer', 'phone' => '9876543210']);
        PmApplication::create([
            'user_id' => $applicant->id,
            'business_name' => 'Colive',
            'status' => 'pending',
        ]);

        $admin = $this->makeUser(['super_admin']);

        $this->actingAs($admin)->getJson('/api/v1/admin/pm-applications')
            ->assertOk()
            ->assertJsonFragment([
                'applicant_name' => 'Santhosh Programmer',
                'applicant_phone' => '9876543210',
                'business_name' => 'Colive',
            ]);
    }
}
