<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\RentPayment;
use App\Models\TenantProfile;

class RazorpayPaymentTest extends ApiTestCase
{
    private function makeDuePayment($pm, $tenant): RentPayment
    {
        $listing = $this->makeListing($pm);
        $profile = TenantProfile::create(['user_id' => $tenant->id]);
        $lease = Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
            'status' => 'active',
        ]);

        return RentPayment::create(['lease_id' => $lease->id, 'amount' => 20000, 'period_month' => now()->startOfMonth(), 'status' => 'due']);
    }

    public function test_order_creation_fails_cleanly_without_razorpay_keys_configured(): void
    {
        config(['services.razorpay.key_id' => null]);
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $payment = $this->makeDuePayment($pm, $tenant);

        $this->actingAs($tenant)
            ->postJson("/api/v1/rent-payments/{$payment->id}/razorpay/order")
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'razorpay_not_configured');
    }

    public function test_a_stranger_cannot_create_an_order_for_someone_elses_payment(): void
    {
        config(['services.razorpay.key_id' => 'rzp_test_fake']);
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $stranger = $this->makeUser(['tenant']);
        $payment = $this->makeDuePayment($pm, $tenant);

        $this->actingAs($stranger)
            ->postJson("/api/v1/rent-payments/{$payment->id}/razorpay/order")
            ->assertForbidden();
    }

    public function test_already_paid_payment_cannot_start_a_new_order(): void
    {
        config(['services.razorpay.key_id' => 'rzp_test_fake']);
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $payment = $this->makeDuePayment($pm, $tenant);
        $payment->update(['status' => 'paid']);

        $this->actingAs($tenant)
            ->postJson("/api/v1/rent-payments/{$payment->id}/razorpay/order")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'already_paid');
    }

    public function test_webhook_rejects_missing_or_wrong_signature(): void
    {
        config(['services.razorpay.webhook_secret' => 'whsec_test']);

        $this->postJson('/api/v1/rent-payments/razorpay-webhook', ['event' => 'payment.captured'])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'invalid_signature');

        $this->postJson(
            '/api/v1/rent-payments/razorpay-webhook',
            ['event' => 'payment.captured'],
            ['X-Razorpay-Signature' => 'not-a-real-signature']
        )->assertStatus(400)->assertJsonPath('error.code', 'invalid_signature');
    }

    public function test_webhook_marks_payment_paid_with_a_valid_signature(): void
    {
        $secret = 'whsec_test';
        config(['services.razorpay.webhook_secret' => $secret]);

        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $payment = $this->makeDuePayment($pm, $tenant);
        $payment->update(['razorpay_order_id' => 'order_fake123']);

        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_fake456', 'order_id' => 'order_fake123']]],
        ]);
        $signature = hash_hmac('sha256', $body, $secret);

        $response = $this->call('POST', '/api/v1/rent-payments/razorpay-webhook', [], [], [], [
            'HTTP_X-Razorpay-Signature' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $body);

        $response->assertOk()->assertJsonPath('data.handled', true);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('pay_fake456', $payment->fresh()->razorpay_payment_id);
        $this->assertDatabaseHas('notifications', ['user_id' => $tenant->id, 'type' => 'lease', 'title' => 'Rent payment received']);
    }
}
