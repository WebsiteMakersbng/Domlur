<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Api\V1\Marketplace\EnquiryController as PublicEnquiryController;
use App\Http\Controllers\Controller;
use App\Http\Resources\EnquiryPresenter;
use App\Models\MarketplaceEnquiry;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\ContactLeakDetector;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A business's Enquiries inbox: site visit requests and offers from customers. The customer is shown by first name only;
 * replies are leak-checked like the customer's note, so neither side can use this to swap contact details.
 */
class EnquiryController extends Controller
{
    use Concerns;

    public function __construct(private NotificationDispatcher $notifications, private AuditLogger $audit) {}

    public function index(Request $request, Vendor $vendor)
    {
        $request->validate(['status' => ['nullable', 'string', Rule::in(['all', 'new', 'accepted', 'declined', 'closed'])]]);
        $status = $request->input('status', 'all');

        $q = MarketplaceEnquiry::where('vendor_id', $vendor->id)->with(['listing.category', 'user:id,name']);
        if ($status !== 'all') {
            $q->where('status', $status);
        }
        $page = $q->orderByDesc('created_at')->orderByDesc('id')->paginate(min(50, max(1, $request->integer('per_page', 20))));

        return ApiResponse::ok($page->getCollection()->map(fn ($e) => EnquiryPresenter::forVendor($e))->values(), meta: [
            'page' => $page->currentPage(), 'total' => $page->total(), 'total_pages' => $page->lastPage(),
            'new_count' => MarketplaceEnquiry::where('vendor_id', $vendor->id)->where('status', 'new')->count(),
        ]);
    }

    public function respond(Request $request, Vendor $vendor, MarketplaceEnquiry $enquiry)
    {
        // Resolved by id, then scoped by hand: another business's request is a 404, never a 403 that confirms it exists.
        if ($enquiry->vendor_id !== $vendor->id) {
            return ApiResponse::error('not_found', 'Not found.', 404);
        }
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(MarketplaceEnquiry::RESPONSES)],
            'reply' => ['nullable', 'string', 'max:500'],
        ]);
        $reply = isset($data['reply']) ? trim($data['reply']) : '';
        if ($reply !== '' && ContactLeakDetector::scan($reply)) {
            return ApiResponse::error('contact_details_not_allowed', PublicEnquiryController::LEAK_MESSAGE, 422);
        }
        if (! in_array($enquiry->status, MarketplaceEnquiry::OPEN, true)) {
            return ApiResponse::error('enquiry_closed', 'This request is already '.$enquiry->status.'.', 409);
        }

        $enquiry->update([
            'status' => $data['status'],
            'vendor_reply' => $reply !== '' ? $reply : $enquiry->vendor_reply,
            'responded_at' => now(),
            'open_key' => in_array($data['status'], MarketplaceEnquiry::OPEN, true) ? $enquiry->open_key : null,
        ]);
        $enquiry->load(['listing.category', 'user']);

        $this->audit->log('marketplace.enquiry_responded', $request->user(), $enquiry, [
            'vendor_id' => $vendor->id, 'listing_id' => $enquiry->listing_id, 'status' => $enquiry->status,
        ]);

        $what = match ($enquiry->kind) {
            'visit' => 'visit request',
            'offer' => 'offer',
            'apply' => 'job application',
            default => 'request',
        };
        $title = "Your $what was ".$enquiry->status;
        $actor = $enquiry->kind === 'apply' ? 'The employer ' : 'The business ';
        $message = $actor.$enquiry->status." your $what for “{$enquiry->listing?->title}”."
            .($reply !== '' ? " Their reply: $reply" : '');
        if ($enquiry->user) {
            $this->notifications->notify($enquiry->user, 'marketplace', $title, $message);
        }

        return ApiResponse::ok(EnquiryPresenter::forVendor($enquiry), message: 'Reply sent.');
    }
}
