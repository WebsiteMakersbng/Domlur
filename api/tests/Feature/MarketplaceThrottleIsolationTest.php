<?php

namespace Tests\Feature;

class MarketplaceThrottleIsolationTest extends ApiTestCase
{
    public function test_browsing_the_directory_does_not_consume_password_login_attempts(): void
    {
        config(['marketplace.enabled' => true]);
        $this->makeUser(['tenant'], ['email' => 'browser@example.test', 'password' => 'FictionalPassword123']);
        for ($i = 0; $i < 12; $i++) {
            $this->getJson('/api/v1/marketplace/categories')->assertOk();
        }
        $this->postJson('/api/v1/auth/login', [
            'email' => 'browser@example.test', 'password' => 'FictionalPassword123',
        ])->assertOk();
    }

    public function test_login_still_limits_repeated_failed_attempts(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'absent@example.test', 'password' => 'FictionalPassword123',
            ])->assertUnauthorized();
        }
        $this->postJson('/api/v1/auth/login', [
            'email' => 'absent@example.test', 'password' => 'FictionalPassword123',
        ])->assertStatus(429);
    }

    public function test_pictures_do_not_consume_the_page_data_allowance(): void
    {
        config(['marketplace.enabled' => true, 'marketplace.rate_limits.public_per_minute' => 2, 'marketplace.rate_limits.media_per_minute' => 3]);

        // Three picture requests (missing pictures still count) leave both page-data requests available.
        $this->getJson('/api/v1/marketplace/listings/missing-listing/photo')->assertNotFound();
        $this->getJson('/api/v1/marketplace/banners/999/image')->assertNotFound();
        $this->getJson('/api/v1/marketplace/listings/missing-listing/photo')->assertNotFound();
        $this->getJson('/api/v1/marketplace/categories')->assertOk();
        $this->getJson('/api/v1/marketplace/categories')->assertOk();

        // Each allowance still has a ceiling.
        $this->getJson('/api/v1/marketplace/categories')->assertStatus(429);
        $this->getJson('/api/v1/marketplace/banners/999/image')->assertStatus(429);
    }

    public function test_vendor_reads_do_not_consume_onboarding_or_report_attempts(): void
    {
        config(['marketplace.enabled' => true]);
        $user = $this->makeUser(['tenant']);
        $this->withToken($user->createToken('functional-test')->plainTextToken);
        for ($i = 0; $i < 12; $i++) {
            $this->getJson('/api/v1/vendor/businesses')->assertOk();
        }
        $this->postJson('/api/v1/vendor/businesses', [])->assertUnprocessable();
        $this->postJson('/api/v1/marketplace/listings/missing-listing/report', [
            'reason_code' => 'wrong_info',
        ])->assertNotFound();
    }
}
