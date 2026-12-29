<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\CouponController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\BannerReviewController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\BillingOrderController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\CategoryController as AdminCatalogCategoryController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\EntitlementController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\ListingReviewController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\PlanController as AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\ReportReviewController;
use App\Http\Controllers\Api\V1\Admin\Marketplace\VendorReviewController;
use App\Http\Controllers\Api\V1\Admin\ModerationController;
use App\Http\Controllers\Api\V1\Admin\PmApplicationController;
use App\Http\Controllers\Api\V1\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Api\V1\Admin\ReviewModerationController;
use App\Http\Controllers\Api\V1\Admin\TenantKycController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\LeaseController;
use App\Http\Controllers\Api\V1\ListingController;
use App\Http\Controllers\Api\V1\ListingReportController as PropertyListingReportController;
use App\Http\Controllers\Api\V1\ListingTenantController;
use App\Http\Controllers\Api\V1\MaintenanceTicketController;
use App\Http\Controllers\Api\V1\Marketplace\BannerController as PublicBannerController;
use App\Http\Controllers\Api\V1\Marketplace\BillingController as MarketplaceBillingController;
use App\Http\Controllers\Api\V1\Marketplace\BillingWebhookController;
use App\Http\Controllers\Api\V1\Marketplace\CategoryController as CatalogCategoryController;
use App\Http\Controllers\Api\V1\Marketplace\ContactRevealController;
use App\Http\Controllers\Api\V1\Marketplace\ListingController as CatalogListingController;
use App\Http\Controllers\Api\V1\Marketplace\ListingReportController;
use App\Http\Controllers\Api\V1\Marketplace\EnquiryController as MarketplaceEnquiryController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PasswordAuthController;
use App\Http\Controllers\Api\V1\Pm\ReportController as PmReportController;
use App\Http\Controllers\Api\V1\Pm\ReviewModerationController as PmReviewModerationController;
use App\Http\Controllers\Api\V1\Pm\TenantKycController as PmTenantKycController;
use App\Http\Controllers\Api\V1\PmApplicationSubmitController;
use App\Http\Controllers\Api\V1\PropertyApplicationController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Controllers\Api\V1\RentPaymentController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\TechnicianController;
use App\Http\Controllers\Api\V1\Vendor\BannerController as VendorBannerController;
use App\Http\Controllers\Api\V1\Vendor\BillingController as VendorBillingController;
use App\Http\Controllers\Api\V1\Vendor\BusinessController as VendorBusinessController;
use App\Http\Controllers\Api\V1\Vendor\EnquiryController as VendorEnquiryController;
use App\Http\Controllers\Api\V1\Vendor\ListingController as VendorListingController;
use App\Http\Controllers\Api\V1\Vendor\PerformanceController as VendorPerformanceController;
use App\Http\Controllers\Api\V1\Vendor\PlanTransitionController as VendorPlanTransitionController;
use App\Http\Controllers\Api\V1\VisitRequestController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/ping', fn () => ApiResponse::ok([
        'service' => 'Domlur.com API',
        'status' => 'up',
        'php' => PHP_VERSION,
    ]));

    Route::post('/auth/firebase', [AuthController::class, 'firebase'])->middleware('throttle:20,1');
    Route::post('/auth/msg91/verify', [AuthController::class, 'verifyMsg91Otp'])->middleware('throttle:20,1');
    Route::post('/auth/msg91/admin-verify', [AuthController::class, 'verifyAdminOtp'])->middleware('throttle:10,1');
    Route::post('/auth/msg91/complete-signup', [AuthController::class, 'completePhoneSignup'])->middleware('throttle:10,1');
    Route::post('/auth/register', [PasswordAuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [PasswordAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [PasswordAuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [PasswordAuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/me', [MeController::class, 'show']);
        Route::put('/me', [MeController::class, 'update']);
        Route::put('/me/notification-preferences', [MeController::class, 'updateNotificationPreferences']);
        Route::get('/me/listings', [MeController::class, 'myListings']);
        Route::get('/me/tenant-profile', [MeController::class, 'tenantProfile']);
        Route::put('/me/tenant-profile', [MeController::class, 'updateTenantProfile']);
        Route::get('/me/tenant-profile/kyc-document', [MeController::class, 'tenantKycDocument']);
    });

    // Directory marketplace (slice 1: catalog). Entirely behind MARKETPLACE_ENABLED —
    // when off, every route below answers 404 and the property product is untouched.
    // Public reads expose an explicit allowlist only and no contact data (see CatalogPresenter).
    Route::middleware(['marketplace.enabled', 'marketplace.transitions', 'throttle:marketplace-public'])->prefix('marketplace')->group(function () {
        Route::get('/categories', [CatalogCategoryController::class, 'index']);
        Route::get('/categories/{slug}', [CatalogCategoryController::class, 'show']);
        Route::get('/listings', [CatalogListingController::class, 'index']);
        Route::get('/featured', [CatalogListingController::class, 'featured']);
        Route::get('/listings/{slug}', [CatalogListingController::class, 'show']);
        Route::get('/banners', [PublicBannerController::class, 'index']);
        Route::get('/report-reasons', [ListingReportController::class, 'reasons']);
    });

    // The pictures those pages show. Same visibility rules, separate rate limit.
    Route::middleware(['marketplace.enabled', 'marketplace.transitions', 'throttle:marketplace-media'])->prefix('marketplace')->group(function () {
        Route::get('/listings/{slug}/photo', [CatalogListingController::class, 'photo']);
        Route::get('/listings/{slug}/video', [CatalogListingController::class, 'video']);
        Route::get('/banners/{id}/image', [PublicBannerController::class, 'image'])->whereNumber('id');
    });

    // Protected contact reveal (slice 4). Signed in + active customer pass + eligible listing on EVERY request; no caching.
    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'marketplace.transitions'])->prefix('marketplace/listings/{slug}')->group(function () {
        Route::post('/reveal-contact', [ContactRevealController::class, 'reveal'])->middleware('throttle:30,1,marketplace-reveal');
        Route::get('/contact', [ContactRevealController::class, 'show'])->middleware('throttle:60,1,marketplace-contact');
    });

    // Report this listing (slice 6). Signed in; throttled; one open report per person per listing.
    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'marketplace.transitions', 'throttle:10,1,marketplace-report'])->post('/marketplace/listings/{slug}/report', [ListingReportController::class, 'store']);

    // Book a site visit / make an offer. Free for any signed-in customer; one open request of a kind per listing; no contact exchanged.
    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'marketplace.transitions', 'throttle:10,60,marketplace-enquiry'])->post('/marketplace/listings/{slug}/enquiries', [MarketplaceEnquiryController::class, 'store']);
    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'throttle:60,1,marketplace-enquiries'])->get('/marketplace/enquiries', [MarketplaceEnquiryController::class, 'index']);

    // Vendor portal (slice 2). Every {vendor} route is resolved from the caller's own memberships
    // (EnsureVendorMember): someone else's business, listing or banner is a 404.
    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'throttle:120,1,marketplace-vendor'])->prefix('vendor')->group(function () {
        Route::get('/businesses', [VendorBusinessController::class, 'index']);
        Route::post('/businesses', [VendorBusinessController::class, 'store'])->middleware('throttle:10,1,marketplace-onboarding');
        Route::get('/categories/{slug}/fields', [VendorListingController::class, 'categoryFields']);

        Route::middleware('vendor.member')->scopeBindings()->prefix('businesses/{vendor}')->group(function () {
            Route::get('/', [VendorBusinessController::class, 'show']);
            Route::put('/', [VendorBusinessController::class, 'update']);
            Route::post('/submit', [VendorBusinessController::class, 'submit']);

            Route::get('/performance', [VendorPerformanceController::class, 'show']);

            Route::get('/plan-transition', [VendorPlanTransitionController::class, 'show']);
            Route::put('/plan-transition/selection', [VendorPlanTransitionController::class, 'save']);
            Route::delete('/plan-transition/selection', [VendorPlanTransitionController::class, 'clear']);

            Route::get('/enquiries', [VendorEnquiryController::class, 'index']);
            Route::post('/enquiries/{enquiry}/respond', [VendorEnquiryController::class, 'respond']);

            Route::get('/billing', [VendorBillingController::class, 'show']);
            Route::post('/billing/orders', [VendorBillingController::class, 'createOrder']);
            Route::get('/billing/orders/{order}', [VendorBillingController::class, 'showOrder']);

            Route::get('/listings', [VendorListingController::class, 'index']);
            Route::post('/listings', [VendorListingController::class, 'store']);
            Route::get('/listings/{listing}', [VendorListingController::class, 'show']);
            Route::get('/listings/{listing}/photo', [VendorListingController::class, 'photo']);
            Route::get('/listings/{listing}/video', [VendorListingController::class, 'video']);
            Route::put('/listings/{listing}', [VendorListingController::class, 'update']);
            Route::post('/listings/{listing}/submit', [VendorListingController::class, 'submit']);
            Route::post('/listings/{listing}/archive', [VendorListingController::class, 'archive']);
            Route::post('/listings/{listing}/restore', [VendorListingController::class, 'restore']);
            Route::delete('/listings/{listing}', [VendorListingController::class, 'destroy']);
            Route::post('/listings/{listing}/resume', [VendorListingController::class, 'resume']);

            Route::get('/banners', [VendorBannerController::class, 'index']);
            Route::post('/banners', [VendorBannerController::class, 'store']);
            Route::get('/banners/{banner}', [VendorBannerController::class, 'show']);
            Route::post('/banners/{banner}', [VendorBannerController::class, 'update']); // multipart-friendly (POST + fields)
            Route::delete('/banners/{banner}', [VendorBannerController::class, 'destroy']);
            Route::post('/banners/{banner}/submit', [VendorBannerController::class, 'submit']);
            Route::post('/banners/{banner}/withdraw', [VendorBannerController::class, 'withdraw']);
            Route::post('/banners/{banner}/resume', [VendorBannerController::class, 'resume']);
            Route::post('/banners/{banner}/revision/withdraw', [VendorBannerController::class, 'withdrawRevision']);
            Route::get('/banners/{banner}/revision/image', [VendorBannerController::class, 'revisionImage']);
            Route::get('/banners/{banner}/image', [VendorBannerController::class, 'image']);
        });
    });

    // Marketplace billing (slice 3, sandbox). Separate from rent payments: own tables, routes and secret.
    Route::middleware(['marketplace.enabled', 'throttle:120,1,marketplace-plans'])->get('/marketplace/billing/plans', [MarketplaceBillingController::class, 'plans']);
    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'throttle:60,1,marketplace-billing'])->prefix('marketplace/billing')->group(function () {
        Route::get('/customer', [MarketplaceBillingController::class, 'customer']);
        Route::post('/customer/orders', [MarketplaceBillingController::class, 'createOrder']);
        Route::get('/orders/{order}', [MarketplaceBillingController::class, 'showOrder']);
        Route::post('/orders/{order}/sandbox-payment', [MarketplaceBillingController::class, 'simulate']);
    });
    // Public: the HMAC signature over the raw body is the only credential.
    Route::middleware(['marketplace.enabled', 'throttle:300,1,marketplace-webhook'])->post('/marketplace/billing/webhooks/sandbox', [BillingWebhookController::class, 'sandbox']);

    // Staff (slice 2). Separate permissions: moderation, support (read-only), billing, super-admin.
    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'marketplace.transitions', 'throttle:240,1,marketplace-admin'])->prefix('admin/marketplace')->group(function () {
        Route::middleware('permission:marketplace.vendors.view')->group(function () {
            Route::get('/vendors', [VendorReviewController::class, 'index']);
            Route::get('/vendors/{vendor}', [VendorReviewController::class, 'show']);
        });
        Route::middleware('permission:marketplace.vendors.review')->group(function () {
            Route::post('/vendors/{vendor}/verify', [VendorReviewController::class, 'verify']);
            Route::post('/vendors/{vendor}/reject', [VendorReviewController::class, 'reject']);
            Route::post('/vendors/{vendor}/profile/approve', [VendorReviewController::class, 'approveProfile']);
            Route::post('/vendors/{vendor}/profile/reject', [VendorReviewController::class, 'rejectProfile']);
            Route::put('/vendors/{vendor}', [VendorReviewController::class, 'update']);
        });
        Route::middleware('permission:marketplace.vendors.suspend')->group(function () {
            Route::get('/vendors/{vendor}/suspension-preview', [VendorReviewController::class, 'suspensionPreview']);
            Route::post('/vendors/{vendor}/suspend', [VendorReviewController::class, 'suspend']);
            Route::post('/vendors/{vendor}/reinstate', [VendorReviewController::class, 'reinstate']);
            Route::delete('/vendors/{vendor}', [VendorReviewController::class, 'destroy']);
        });

        Route::middleware('permission:marketplace.content.review')->group(function () {
            Route::get('/listings', [ListingReviewController::class, 'index']);
            Route::get('/listings/queue', [ListingReviewController::class, 'queue']);
            Route::get('/listings/{listing}', [ListingReviewController::class, 'show']);
            Route::get('/listings/{listing}/photo', [ListingReviewController::class, 'photo']);
            Route::get('/listing-revisions/{revision}/photo', [ListingReviewController::class, 'revisionPhoto']);
            Route::get('/listings/{listing}/video', [ListingReviewController::class, 'video']);
            Route::get('/listing-revisions/{revision}/video', [ListingReviewController::class, 'revisionVideo']);
            Route::post('/listings/{listing}/approve', [ListingReviewController::class, 'approve']);
            Route::post('/listings/{listing}/reject', [ListingReviewController::class, 'reject']);
            Route::post('/listings/{listing}/request-changes', [ListingReviewController::class, 'requestChanges']);
            Route::post('/listings/{listing}/publish', [ListingReviewController::class, 'publish']);
            Route::put('/listings/{listing}', [ListingReviewController::class, 'update']);
            Route::post('/listing-revisions/{revision}/approve', [ListingReviewController::class, 'approveRevision']);
            Route::post('/listing-revisions/{revision}/reject', [ListingReviewController::class, 'rejectRevision']);

            Route::get('/banners/queue', [BannerReviewController::class, 'queue']);
            Route::get('/banners/{banner}/image', [BannerReviewController::class, 'image']);
            Route::post('/banners/{banner}/approve', [BannerReviewController::class, 'approve']);
            Route::post('/banners/{banner}/reject', [BannerReviewController::class, 'reject']);
            Route::get('/banner-revisions/{revision}/image', [BannerReviewController::class, 'revisionImage']);
            Route::post('/banner-revisions/{revision}/approve', [BannerReviewController::class, 'approveRevision']);
            Route::post('/banner-revisions/{revision}/reject', [BannerReviewController::class, 'rejectRevision']);
        });
        Route::middleware('permission:marketplace.content.stop')->group(function () {
            Route::post('/listings/{listing}/stop', [ListingReviewController::class, 'stop']);
            Route::delete('/listings/{listing}', [ListingReviewController::class, 'destroy']);
            Route::post('/banners/{banner}/stop', [BannerReviewController::class, 'stop']);
        });

        Route::middleware('permission:marketplace.reports.handle')->group(function () {
            Route::get('/reports', [ReportReviewController::class, 'index']);
            Route::post('/reports/{report}/resolve', [ReportReviewController::class, 'resolve']);
            Route::post('/reports/{report}/dismiss', [ReportReviewController::class, 'dismiss']);
        });

        Route::middleware('permission:marketplace.billing.view')->group(function () {
            Route::get('/billing/orders', [BillingOrderController::class, 'index']);
            Route::get('/billing/orders/{order}', [BillingOrderController::class, 'show']);
        });
        Route::middleware('permission:marketplace.billing.view')->get('/vendors/{vendor}/entitlements', [EntitlementController::class, 'index']);
        Route::middleware('permission:marketplace.billing.grant')->post('/vendors/{vendor}/entitlements', [EntitlementController::class, 'store']);
        Route::middleware('permission:marketplace.billing.grant')->post('/vendors/{vendor}/entitlements/{entitlement}/revoke', [EntitlementController::class, 'revoke']);
    });

    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'marketplace.transitions', 'permission:marketplace.categories.manage'])->prefix('admin/marketplace')->group(function () {
        Route::get('/categories', [AdminCatalogCategoryController::class, 'index']);
        Route::post('/categories', [AdminCatalogCategoryController::class, 'store']);
        Route::put('/categories/{category}', [AdminCatalogCategoryController::class, 'update']);
        Route::post('/categories/{category}/archive', [AdminCatalogCategoryController::class, 'archive']);
        Route::post('/categories/{category}/restore', [AdminCatalogCategoryController::class, 'restore']);
        Route::post('/categories/{category}/fields', [AdminCatalogCategoryController::class, 'storeField']);
        Route::put('/fields/{field}', [AdminCatalogCategoryController::class, 'updateField']);
        Route::post('/fields/{field}/archive', [AdminCatalogCategoryController::class, 'archiveField']);
    });

    Route::middleware(['auth:sanctum', 'marketplace.enabled', 'marketplace.transitions', 'permission:marketplace.plans.manage'])->prefix('admin/marketplace')->group(function () {
        Route::get('/plans', [AdminPlanController::class, 'index']);
        Route::post('/plans', [AdminPlanController::class, 'store']);
        Route::put('/plans/{plan}', [AdminPlanController::class, 'update']);
        Route::delete('/plans/{plan}', [AdminPlanController::class, 'destroy']);
    });

    Route::get('/cities', [ReferenceController::class, 'cities']);
    Route::get('/localities', [ReferenceController::class, 'localities']);
    Route::get('/amenities', [ReferenceController::class, 'amenities']);
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::post('/settings', [SettingsController::class, 'update'])->middleware(['auth:sanctum', 'admin']);

    // Browsing and full detail are public by design — see ListingController.
    Route::get('/listings', [ListingController::class, 'index']);
    Route::get('/listings/{listing}', [ListingController::class, 'show']);
    Route::get('/listings/{listing}/photos/{photo}', [ListingController::class, 'showPhoto'])
        ->scopeBindings()->name('listings.photos.show');
    Route::get('/listing-report-reasons', [PropertyListingReportController::class, 'reasons']);
    Route::middleware(['auth:sanctum', 'throttle:10,1'])->post('/listings/{listing}/report', [PropertyListingReportController::class, 'store']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/listings', [ListingController::class, 'store']);
        Route::put('/listings/{listing}', [ListingController::class, 'update']);
        Route::delete('/listings/{listing}', [ListingController::class, 'destroy']);
        Route::post('/listings/{listing}/bump', [ListingController::class, 'bump']);
        Route::post('/listings/{listing}/reveal-contact', [ListingController::class, 'revealContact']);
        Route::post('/listings/{id}/restore', [ListingController::class, 'restore'])->whereNumber('id');
        Route::get('/listings/{listing}/photos', [ListingController::class, 'photos']);
        Route::post('/listings/{listing}/photos', [ListingController::class, 'addPhoto']);
        Route::delete('/listing-photos/{listingPhoto}', [ListingController::class, 'removePhoto']);

        Route::get('/favorites', [FavoriteController::class, 'index']);
        Route::post('/favorites/{listing}', [FavoriteController::class, 'store']);
        Route::delete('/favorites/{listing}', [FavoriteController::class, 'destroy']);

        Route::get('/leads', [LeadController::class, 'index']);
        Route::get('/leads/mine', [LeadController::class, 'mine']);

        Route::get('/maintenance-tickets', [MaintenanceTicketController::class, 'index']);
        Route::post('/maintenance-tickets', [MaintenanceTicketController::class, 'store']);
        Route::put('/maintenance-tickets/{maintenanceTicket}', [MaintenanceTicketController::class, 'update']);
        Route::post('/maintenance-tickets/{maintenanceTicket}/assign', [MaintenanceTicketController::class, 'assign']);
        Route::post('/maintenance-tickets/{maintenanceTicket}/accept', [MaintenanceTicketController::class, 'accept']);
        Route::post('/maintenance-tickets/{maintenanceTicket}/photos', [MaintenanceTicketController::class, 'addPhoto']);

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);

        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::post('/conversations', [ConversationController::class, 'store']);
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
        Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'sendMessage']);
        Route::post('/conversations/{conversation}/read', [ConversationController::class, 'markRead']);

        Route::post('/reviews', [ReviewController::class, 'store']);

        Route::post('/rent-payments/{rentPayment}/mark-paid', [RentPaymentController::class, 'markPaid']);
        Route::post('/rent-payments/{rentPayment}/razorpay/order', [RentPaymentController::class, 'createOrder']);
        Route::get('/leases/{lease}/rent-payments', [RentPaymentController::class, 'index']);
        Route::post('/leases/{lease}/rent-payments', [RentPaymentController::class, 'store']);

        // Owner invites/links a tenant to their listing — policy-gated same as other listing writes.
        Route::post('/listings/{listing}/tenants', [ListingTenantController::class, 'store']);

        Route::post('/property-applications', [PropertyApplicationController::class, 'store']);
        Route::get('/property-applications', [PropertyApplicationController::class, 'index']);
        Route::get('/property-applications/{propertyApplication}', [PropertyApplicationController::class, 'show']);
        Route::put('/property-applications/{propertyApplication}/status', [PropertyApplicationController::class, 'updateStatus']);
        Route::post('/property-applications/{propertyApplication}/withdraw', [PropertyApplicationController::class, 'withdraw']);

        Route::post('/visit-requests', [VisitRequestController::class, 'store']);
        Route::get('/visit-requests', [VisitRequestController::class, 'index']);
        Route::put('/visit-requests/{visitRequest}/status', [VisitRequestController::class, 'updateStatus']);
        Route::post('/visit-requests/{visitRequest}/cancel', [VisitRequestController::class, 'cancel']);

        Route::get('/announcements', [AnnouncementController::class, 'index']);
        Route::post('/announcements', [AnnouncementController::class, 'store']);
        Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update']);
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy']);

        Route::post('/technicians', [TechnicianController::class, 'store']);
        Route::get('/technicians', [TechnicianController::class, 'index']);
        Route::get('/technicians/types', [TechnicianController::class, 'types']);
        Route::put('/technicians/{technicianProfile}/status', [TechnicianController::class, 'updateStatus']);

        Route::post('/pm-applications', [PmApplicationSubmitController::class, 'store']);

        Route::get('/leases', [LeaseController::class, 'index']);
        Route::get('/me/leases', [LeaseController::class, 'mine']);
        Route::post('/leases/{lease}/renewal-request', [LeaseController::class, 'requestRenewal']);
        Route::post('/leases/{lease}/renew', [LeaseController::class, 'renew']);
        Route::put('/leases/{lease}/checklist', [LeaseController::class, 'updateChecklist']);
        Route::put('/leases/{lease}/status', [LeaseController::class, 'updateStatus']);
        Route::post('/leases/{lease}/deposit/deduction', [LeaseController::class, 'addDepositDeduction']);
        Route::post('/leases/{lease}/deposit/refund', [LeaseController::class, 'refundDeposit']);
        Route::post('/leases/{lease}/sign', [LeaseController::class, 'sign']);

        Route::get('/listings/{listing}/documents', [DocumentController::class, 'listingIndex']);
        Route::post('/listings/{listing}/documents', [DocumentController::class, 'listingStore']);
        Route::get('/leases/{lease}/documents', [DocumentController::class, 'leaseIndex']);
        Route::post('/leases/{lease}/documents', [DocumentController::class, 'leaseStore']);
        Route::get('/documents/{document}', [DocumentController::class, 'show']);
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);

        Route::get('/pm/reports/occupancy', [PmReportController::class, 'occupancy']);
        Route::get('/pm/reports/maintenance', [PmReportController::class, 'maintenance']);
        Route::get('/pm/reports/property-performance', [PmReportController::class, 'propertyPerformance']);

        Route::get('/pm/tenant-kyc/pending', [PmTenantKycController::class, 'pending']);
        Route::put('/pm/tenant-kyc/{tenantProfile}/review', [PmTenantKycController::class, 'review']);
        Route::get('/pm/tenant-kyc/{tenantProfile}/document', [PmTenantKycController::class, 'document']);

        Route::get('/pm/reviews/pending', [PmReviewModerationController::class, 'pending']);
        Route::put('/pm/reviews/{review}/status', [PmReviewModerationController::class, 'updateStatus']);
    });

    // Public — Razorpay calls this server-to-server; signature verification inside
    // the controller is what authenticates the request, not a user session.
    Route::post('/rent-payments/razorpay-webhook', [RentPaymentController::class, 'handleWebhook']);

    // Public — a prospective tenant contacting an owner needs no account. Throttled by the
    // dedicated 'leads' limiter (AppServiceProvider) since anyone can call it.
    Route::post('/leads', [LeadController::class, 'store'])->middleware('throttle:leads');
    Route::get('/reviews', [ReviewController::class, 'index']);
    Route::get('/reviews/summary', [ReviewController::class, 'summary']);

    Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
        Route::get('/listings/pending', [ModerationController::class, 'pendingListings']);
        Route::get('/listings/counts', [ModerationController::class, 'listingCounts']);
        Route::get('/listings', [ModerationController::class, 'allListings']);
        Route::put('/listings/{listing}/status', [ModerationController::class, 'updateListingStatus']);
        Route::get('/users', [ModerationController::class, 'users']);
        Route::put('/users/{user}', [ModerationController::class, 'updateUser']);
        Route::put('/users/{user}/roles', [ModerationController::class, 'updateUserRoles']);
        Route::put('/users/{user}/status', [ModerationController::class, 'updateUserStatus']);

        Route::get('/coupons', [CouponController::class, 'index']);
        Route::post('/coupons', [CouponController::class, 'store']);
        Route::put('/coupons/{coupon}', [CouponController::class, 'update']);
        Route::delete('/coupons/{coupon}', [CouponController::class, 'destroy']);

        Route::get('/tenant-kyc/pending', [TenantKycController::class, 'pending']);
        Route::get('/tenant-kyc/{tenantProfile}/document', [TenantKycController::class, 'document']);

        Route::get('/pm-applications', [PmApplicationController::class, 'index']);
        Route::put('/pm-applications/{pmApplication}/review', [PmApplicationController::class, 'review']);

        Route::get('/reviews/pending', [ReviewModerationController::class, 'index']);

        Route::get('/listing-reports', [PropertyListingReportController::class, 'index']);
        Route::post('/listing-reports/{report}', [PropertyListingReportController::class, 'handle']);

        Route::get('/audit-log', [AuditLogController::class, 'index']);

        Route::get('/reports/user-growth', [AdminReportController::class, 'userGrowth']);
        Route::get('/reports/pm-performance', [AdminReportController::class, 'pmPerformance']);
    });
});
