<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogBanner;
use App\Models\CatalogBannerRevision;
use App\Models\Vendor;
use App\Rules\SafeBannerUrl;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\QuotaException;
use App\Services\Marketplace\QuotaGuard;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * A vendor's own banner campaigns. Status: draft -> pending -> approved | rejected (staff);
 * rejected -> draft (edit); pending|approved -> stopped (vendor ends it); staff can also stop.
 * Creatives live on the PRIVATE disk; a vendor previews through an owner-only route.
 */
class BannerController extends Controller
{
    use Concerns;

    public function __construct(private QuotaGuard $quota, private AuditLogger $audit)
    {
    }

    public function index(Request $request, Vendor $vendor)
    {
        return ApiResponse::ok($vendor->banners()->with('latestRevision')->orderByDesc('id')->get()
            ->map(fn ($b) => VendorPresenter::banner($b, $this->previewRoute($vendor, $b), withFlags: true))->values());
    }

    public function show(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        return ApiResponse::ok(VendorPresenter::banner($banner->load('latestRevision'), $this->previewRoute($vendor, $banner), withFlags: true));
    }

    public function store(Request $request, Vendor $vendor)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }

        $data = $request->validate($this->rules(creating: true));
        if ($bad = $this->extraChecks($request, $data['starts_at'], $data['ends_at'])) {
            return $bad;
        }

        $file = $request->file('image');
        $banner = $vendor->banners()->create([
            'title' => $data['title'],
            'alt_text' => $data['alt_text'],
            'target_url' => $data['target_url'],
            'placement' => $data['placement'] ?? CatalogBanner::PLACEMENT_HOME_TOP,
            'starts_at' => Carbon::parse($data['starts_at'])->utc(),
            'ends_at' => Carbon::parse($data['ends_at'])->utc(),
            'image_path' => $file->store("banners/{$vendor->id}", 'local'),
            'image_mime' => $file->getMimeType(),
            'status' => 'draft',
        ]);

        $this->audit->log('marketplace.banner_created', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner, $this->previewRoute($vendor, $banner), withFlags: true), message: 'Banner draft saved.', status: 201);
    }

    public function update(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        // A LIVE banner is never edited in place: the change is staged as a revision and the public keeps the approved version.
        if ($banner->status === 'approved') {
            return $this->stageRevision($request, $vendor, $banner);
        }
        if (! in_array($banner->status, ['draft', 'rejected', 'paused'], true)) {
            return ApiResponse::error('locked', "A {$banner->status} banner cannot be edited.", 409);
        }

        $data = $request->validate($this->rules(creating: false));
        $starts = $data['starts_at'] ?? $banner->starts_at->toIso8601String();
        $ends = $data['ends_at'] ?? $banner->ends_at->toIso8601String();
        if ($bad = $this->extraChecks($request, $starts, $ends, hasImage: $request->hasFile('image'))) {
            return $bad;
        }

        $update = array_intersect_key($data, array_flip(['title', 'alt_text', 'target_url', 'placement']));
        $update['starts_at'] = Carbon::parse($starts)->utc();
        $update['ends_at'] = Carbon::parse($ends)->utc();
        if ($request->hasFile('image')) {
            Storage::disk('local')->delete($banner->image_path);
            $file = $request->file('image');
            $update['image_path'] = $file->store("banners/{$vendor->id}", 'local');
            $update['image_mime'] = $file->getMimeType();
        }
        if ($banner->status === 'rejected') {
            $update += ['status' => 'draft', 'review_reason' => null];
        }
        // A paused banner (plan change) is edited in place and stays paused, but it now needs approval again before it can run.
        if ($banner->status === 'paused') {
            $update += ['edited_while_paused' => true];
        }

        $banner->update($update);
        $this->audit->log('marketplace.banner_updated', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), $this->previewRoute($vendor, $banner), withFlags: true));
    }

    public function submit(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($banner->status !== 'draft') {
            return ApiResponse::error('invalid_state', "A {$banner->status} banner cannot be submitted.", 409);
        }
        if ($banner->ends_at->isPast()) {
            return ApiResponse::error('schedule_in_past', 'This banner\'s schedule has already ended; change the dates first.', 422);
        }

        try {
            $this->quota->withSlot($vendor, 'banners', function () use ($banner) {
                $banner->update(['status' => 'pending', 'submitted_at' => now(), 'review_reason' => null]);
            }, countPending: true);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        $this->audit->log('marketplace.banner_submitted', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), $this->previewRoute($vendor, $banner)), message: 'Submitted for review.');
    }

    /**
     * Bring a paused banner back. Needs a free slot, a verified business with an active plan, a schedule that has not ended and no
     * clash with another approved banner in the placement. Unedited = exactly what staff approved, so it runs again at once;
     * edited while paused = sent back for review.
     */
    public function resume(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($banner->status !== 'paused') {
            return ApiResponse::error('invalid_state', "Only a paused banner can be resumed (this one is {$banner->status}).", 409);
        }
        if ($banner->ends_at->isPast()) {
            return ApiResponse::error('schedule_ended', 'This banner\'s schedule has already ended; edit the dates first.', 422);
        }
        $needsReview = (bool) $banner->edited_while_paused;

        // The one-banner-per-placement rule spans businesses: take the same placement-wide lock staff approval uses.
        $lock = null;
        if (! $needsReview) {
            try {
                $lock = Cache::lock('marketplace:banner-placement:'.$banner->placement, 15);
                $lock->block((int) config('marketplace.banners.approval_lock_wait', 10));
            } catch (LockTimeoutException) {
                return ApiResponse::error('busy', 'Another banner change is in progress. Please try again in a moment.', 503);
            }
        }

        try {
            $this->quota->withSlot($vendor, 'banners', function () use ($banner, $needsReview) {
                $fresh = CatalogBanner::whereKey($banner->id)->lockForUpdate()->first();
                if (! $fresh || $fresh->status !== 'paused') {
                    throw new QuotaException('invalid_state', 'That banner is no longer paused.', 409);
                }
                $clear = ['paused_at' => null, 'pause_reason' => null, 'edited_while_paused' => false];
                if ($needsReview) {
                    $fresh->update($clear + ['status' => 'pending', 'submitted_at' => now(), 'review_reason' => null]);

                    return;
                }
                if (CatalogBanner::placementConflicts($fresh->placement, $fresh->starts_at, $fresh->ends_at, $fresh->id)->isNotEmpty()) {
                    // Another business's banner: its id is not revealed.
                    throw new QuotaException('banner_slot_conflict', 'Another approved banner now holds this placement for part of that schedule. Edit the dates, then resume.', 409);
                }
                $fresh->update($clear + ['status' => 'approved']);
            }, countPending: $needsReview);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        } finally {
            $lock?->release();
        }

        $this->audit->log($needsReview ? 'marketplace.banner_resubmitted' : 'marketplace.banner_resumed', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh('latestRevision'), $this->previewRoute($vendor, $banner), withFlags: true),
            message: $needsReview ? 'You edited this banner while it was paused, so it was sent for review.' : 'Banner is running again.');
    }

    /** The vendor ends their own pending or running campaign (frees the slot). */
    public function withdraw(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! in_array($banner->status, ['pending', 'approved', 'paused'], true)) {
            return ApiResponse::error('invalid_state', "A {$banner->status} banner cannot be withdrawn.", 409);
        }
        $banner->update(['status' => 'stopped', 'review_reason' => 'Ended by the vendor.']);
        $this->closePendingRevision($banner);
        $this->audit->log('marketplace.banner_withdrawn', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), $this->previewRoute($vendor, $banner)));
    }

    public function destroy(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! in_array($banner->status, ['draft', 'rejected'], true)) {
            return ApiResponse::error('invalid_state', 'Only a draft or rejected banner can be deleted; withdraw a live one instead.', 409);
        }
        Storage::disk('local')->delete($banner->image_path);
        $banner->delete();
        $this->audit->log('marketplace.banner_deleted', $request->user(), null, ['vendor_id' => $vendor->id, 'banner_id' => $banner->id]);

        return ApiResponse::ok(['deleted' => true]);
    }

    /**
     * Edit a live banner. The change becomes ONE pending revision (a repeat edit replaces it); a rejected revision is corrected by
     * editing again, which starts from the rejected values and files a fresh pending revision. Same field rules, image rules and
     * 90-day / future-schedule checks as a new banner. The banner already holds its plan slot, so the limit is unchanged, but the
     * business must still be verified with an active plan, and a schedule that collides with another approved banner is refused.
     */
    private function stageRevision(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        try {
            $this->quota->requireActive($vendor);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        $data = $request->validate($this->rules(creating: false));
        $latest = $banner->revisions()->latest('id')->first();
        $base = $latest && in_array($latest->status, ['pending', 'rejected'], true) ? $latest : $banner;
        $new = [
            'title' => $data['title'] ?? $base->title,
            'alt_text' => $data['alt_text'] ?? $base->alt_text,
            'target_url' => $data['target_url'] ?? $base->target_url,
            'starts_at' => $data['starts_at'] ?? $base->starts_at->toIso8601String(),
            'ends_at' => $data['ends_at'] ?? $base->ends_at->toIso8601String(),
        ];
        if ($bad = $this->extraChecks($request, $new['starts_at'], $new['ends_at'], hasImage: $request->hasFile('image'))) {
            return $bad;
        }
        $starts = Carbon::parse($new['starts_at'])->utc();
        $ends = Carbon::parse($new['ends_at'])->utc();

        $unchanged = $new['title'] === $banner->title && $new['alt_text'] === $banner->alt_text && $new['target_url'] === $banner->target_url
            && $starts->equalTo($banner->starts_at) && $ends->equalTo($banner->ends_at) && ! $request->hasFile('image')
            && ! ($base instanceof CatalogBannerRevision && $base->image_path);
        if ($unchanged) {
            return ApiResponse::error('no_changes', 'Nothing was changed from the live banner.', 422);
        }
        if (CatalogBanner::placementConflicts($banner->placement, $starts, $ends, $banner->id)->isNotEmpty()) {
            // The other banner belongs to another business, so its id is not revealed here.
            return ApiResponse::error('banner_slot_conflict', 'Another approved banner already holds this placement for part of that schedule. Choose different dates.', 409);
        }

        $file = $request->file('image');
        $stored = $file ? $file->store("banners/{$vendor->id}/revisions", 'local') : null;

        try {
            DB::transaction(function () use ($banner, $new, $starts, $ends, $file, $stored, $latest) {
                $live = CatalogBanner::whereKey($banner->id)->lockForUpdate()->first();
                if (! $live || $live->status !== 'approved') {
                    throw new QuotaException('invalid_state', 'That banner is no longer live.', 409);
                }
                $fields = ['title' => $new['title'], 'alt_text' => $new['alt_text'], 'target_url' => $new['target_url'], 'starts_at' => $starts, 'ends_at' => $ends];
                $pending = $live->revisions()->where('status', 'pending')->first();

                if ($pending) {
                    if ($stored) {
                        $pending->image_path && Storage::disk('local')->delete($pending->image_path);
                        $fields += ['image_path' => $stored, 'image_mime' => $file->getMimeType()];
                    }
                    $pending->update($fields + ['submitted_at' => now()]);

                    return;
                }
                // New pending revision, starting from the rejected one: its uploaded artwork moves across (one owner per file).
                $carry = ['image_path' => null, 'image_mime' => null];
                if ($latest && $latest->status === 'rejected' && $latest->image_path) {
                    if ($stored) {
                        Storage::disk('local')->delete($latest->image_path);
                    } else {
                        $carry = ['image_path' => $latest->image_path, 'image_mime' => $latest->image_mime];
                    }
                    $latest->update(['image_path' => null, 'image_mime' => null]);
                }
                if ($stored) {
                    $carry = ['image_path' => $stored, 'image_mime' => $file->getMimeType()];
                }
                $live->revisions()->create($fields + $carry + ['status' => 'pending', 'pending_for' => $live->id, 'submitted_at' => now()]);
            });
        } catch (QuotaException $e) {
            $stored && Storage::disk('local')->delete($stored);

            return $this->quotaError($e);
        } catch (UniqueConstraintViolationException) {
            $stored && Storage::disk('local')->delete($stored);

            return ApiResponse::error('invalid_state', 'Another edit is being saved. Please try again.', 409);
        }

        $this->audit->log('marketplace.banner_revision_submitted', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh('latestRevision'), $this->previewRoute($vendor, $banner), withFlags: true) + ['revision_pending' => true],
            message: 'Your change is waiting for review. The live banner is unchanged until it is approved.');
    }

    /** Vendor cancels their own waiting edit; the live banner carries on as it was. */
    public function withdrawRevision(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! $this->closePendingRevision($banner)) {
            return ApiResponse::error('invalid_state', 'There is no waiting change to withdraw.', 409);
        }
        $this->audit->log('marketplace.banner_revision_withdrawn', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh('latestRevision'), $this->previewRoute($vendor, $banner), withFlags: true));
    }

    /** Owner-only preview of the artwork of the latest staged or rejected edit (falls back to the live creative). */
    public function revisionImage(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        $rev = $banner->revisions()->latest('id')->first();
        if (! $rev || ! $rev->image_path || ! in_array($rev->status, ['pending', 'rejected'], true)) {
            return $this->image($request, $vendor, $banner);
        }

        return Storage::disk('local')->response($rev->image_path, null, [
            'Content-Type' => $rev->image_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Close a waiting revision (vendor withdrew, or the banner ended). Returns whether there was one. */
    private function closePendingRevision(CatalogBanner $banner): bool
    {
        $pending = $banner->revisions()->where('status', 'pending')->first();
        if (! $pending) {
            return false;
        }
        $pending->image_path && Storage::disk('local')->delete($pending->image_path);
        $pending->update(['status' => 'withdrawn', 'pending_for' => null, 'image_path' => null, 'image_mime' => null]);

        return true;
    }

    /** Owner-only preview of the creative (never public until approved and showable). */
    public function image(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        return Storage::disk('local')->response($banner->image_path, null, [
            'Content-Type' => $banner->image_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $b = config('marketplace.banners');

        return [
            'title' => [$req, 'string', 'min:3', 'max:120'],
            'alt_text' => [$req, 'string', 'min:5', 'max:200'],
            'target_url' => [$req, new SafeBannerUrl],
            'placement' => ['sometimes', Rule::in($b['placements'])],
            'starts_at' => [$req, 'date'],
            'ends_at' => [$req, 'date'],
            'image' => [$creating ? 'required' : 'sometimes', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$b['max_kb'],
                "dimensions:min_width={$b['min_width']},max_width={$b['max_width']}"],
        ];
    }

    /** Schedule sanity and the placement's aspect ratio (the strip is wide and short). */
    private function extraChecks(Request $request, string $starts, string $ends, bool $hasImage = true)
    {
        $s = Carbon::parse($starts);
        $e = Carbon::parse($ends);
        $fail = fn (string $field, string $msg) => ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
            'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.', 'fields' => [$field => [$msg]]],
        ]);

        if ($e->lessThanOrEqualTo($s)) {
            return $fail('ends_at', 'The end must be after the start.');
        }
        if ($e->isPast()) {
            return $fail('ends_at', 'The schedule must end in the future.');
        }
        if ($s->diffInDays($e) > 90) {
            return $fail('ends_at', 'A campaign can run for at most 90 days.');
        }
        if ($hasImage && $request->hasFile('image')) {
            [$w, $h] = @getimagesize($request->file('image')->getRealPath()) ?: [0, 0];
            $ratio = $h > 0 ? $w / $h : 0;
            $cfg = config('marketplace.banners');
            if ($ratio < $cfg['min_ratio'] || $ratio > $cfg['max_ratio']) {
                return $fail('image', "The image must be a wide strip (width between {$cfg['min_ratio']}x and {$cfg['max_ratio']}x its height, e.g. 970x90).");
            }
        }

        return null;
    }

    private function previewRoute(Vendor $vendor, CatalogBanner $banner): string
    {
        return "/vendor/businesses/{$vendor->id}/banners/{$banner->id}/image";
    }
}
