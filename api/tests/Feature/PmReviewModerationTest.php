<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\TechnicianProfile;

class PmReviewModerationTest extends ApiTestCase
{
    public function test_pm_sees_only_pending_reviews_scoped_to_their_own_listing(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $author = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $review = Review::create([
            'review_type' => Review::TYPE_LISTING,
            'listing_id' => $listing->id,
            'author_id' => $author->id,
            'overall_rating' => 4,
            'status' => 'pending',
        ]);

        $this->actingAs($pm)->getJson('/api/v1/pm/reviews/pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $review->id);

        $this->actingAs($strangerPm)->getJson('/api/v1/pm/reviews/pending')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_pm_sees_pending_reviews_about_themself_as_property_manager(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $author = $this->makeUser(['tenant']);

        $review = Review::create([
            'review_type' => Review::TYPE_PROPERTY_MANAGER,
            'reviewee_user_id' => $pm->id,
            'author_id' => $author->id,
            'overall_rating' => 5,
            'status' => 'pending',
        ]);

        $this->actingAs($pm)->getJson('/api/v1/pm/reviews/pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $review->id);
    }

    public function test_pm_sees_pending_reviews_about_a_technician_they_created(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $technician = $this->makeUser(['technician']);
        $author = $this->makeUser(['tenant']);

        TechnicianProfile::create(['user_id' => $technician->id, 'created_by' => $pm->id, 'status' => 'active']);

        $review = Review::create([
            'review_type' => Review::TYPE_TECHNICIAN,
            'reviewee_user_id' => $technician->id,
            'author_id' => $author->id,
            'overall_rating' => 3,
            'status' => 'pending',
        ]);

        $this->actingAs($pm)->getJson('/api/v1/pm/reviews/pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $review->id);

        $this->actingAs($strangerPm)->getJson('/api/v1/pm/reviews/pending')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_pm_can_approve_a_review_about_their_own_listing(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $author = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $review = Review::create([
            'review_type' => Review::TYPE_LISTING,
            'listing_id' => $listing->id,
            'author_id' => $author->id,
            'overall_rating' => 4,
            'status' => 'pending',
        ]);

        $this->actingAs($pm)
            ->putJson("/api/v1/pm/reviews/{$review->id}/status", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_a_non_owning_pm_cannot_moderate_someone_elses_listing_review(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $author = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $review = Review::create([
            'review_type' => Review::TYPE_LISTING,
            'listing_id' => $listing->id,
            'author_id' => $author->id,
            'overall_rating' => 4,
            'status' => 'pending',
        ]);

        $this->actingAs($strangerPm)
            ->putJson("/api/v1/pm/reviews/{$review->id}/status", ['status' => 'approved'])
            ->assertForbidden();
    }

    public function test_admin_cannot_moderate_reviews_only_view_them(): void
    {
        $admin = $this->makeUser(['super_admin']);
        $pm = $this->makeUser(['property_manager']);
        $author = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $review = Review::create([
            'review_type' => Review::TYPE_LISTING,
            'listing_id' => $listing->id,
            'author_id' => $author->id,
            'overall_rating' => 4,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->getJson('/api/v1/admin/reviews/pending')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->putJson("/api/v1/pm/reviews/{$review->id}/status", ['status' => 'approved'])
            ->assertForbidden();
    }
}
