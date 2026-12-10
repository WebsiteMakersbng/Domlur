export type FieldType = 'text' | 'number' | 'select' | 'multiselect' | 'boolean' | 'date';

export interface CatalogCategory {
  slug: string;
  name: string;
  description: string | null;
  icon: string | null;
  listing_count: number;
  /** The "type" choices (only on the category list). */
  type_filter?: { key: string; options: string[] | null } | null;
}

export interface CatalogFilter {
  key: string;
  label: string;
  type: FieldType;
  options: string[] | null;
  /** Where the "Post your ad" page asks for it (type, intent, details, price). */
  step?: 'type' | 'intent' | 'details' | 'price';
}

export interface CatalogLocality {
  id: number;
  slug: string;
  name: string;
  listing_count: number;
}

export interface CatalogCategoryDetail {
  category: CatalogCategory;
  filters: CatalogFilter[];
  localities: CatalogLocality[];
}

export interface CatalogAttribute {
  key: string;
  label: string;
  type: FieldType;
  value: string | number | boolean | string[];
}

/** Exactly the fields the public API returns — it never includes contact details. */
export interface CatalogListing {
  id: number;
  slug: string;
  title: string;
  summary: string | null;
  description?: string | null;
  photo_url?: string | null;
  /** Every photo in display order, cover first. */
  photo_urls?: string[];
  /** The optional video. */
  video_url?: string | null;
  category: { slug: string; name: string };
  city: { slug: string; name: string } | null;
  locality: { id: number; slug: string; name: string } | null;
  attributes: CatalogAttribute[];
  published_at: string | null;
  refreshed_at: string | null;
  /** Detail only. The approximate area for everyone; `exact` only for a viewer with an active contact pass. */
  location?: ListingLocation | null;
}

/** Where a service is. `locked` = it has an exact pin this viewer cannot see (no active pass). */
export interface ListingLocation {
  approx: { lat: number; lng: number; radius_m: number };
  exact: { lat: number; lng: number } | null;
  locked: boolean;
}

export interface CatalogPage {
  total: number;
  page: number;
  per_page: number;
  last_page: number;
}

// ---- Slice 2: vendor portal + staff queues ---------------------------------

export type VendorStatus = 'draft' | 'submitted' | 'verified' | 'rejected' | 'suspended';
export type PlanState = 'unpaid' | 'active' | 'expired' | 'scheduled';
export type ListingStatus = 'draft' | 'pending' | 'published' | 'paused' | 'rejected' | 'archived';
export type BannerStatus = 'draft' | 'pending' | 'approved' | 'paused' | 'rejected' | 'stopped';

export interface Vendor {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  category: { slug: string; name: string } | null;
  locality: { id: number; name: string } | null;
  status: VendorStatus;
  status_reason: string | null;
  submitted_at: string | null;
  reviewed_at: string | null;
  suspended_at: string | null;
  /** Name/description edits of a verified business waiting for staff review (owner and review staff only). */
  pending_profile?: { name?: string; description?: string | null } | null;
  pending_profile_at?: string | null;
  contact?: { phone: string | null; email: string | null; consent_at: string | null } | null;
}

export interface Plan {
  state: PlanState;
  has_renewed: boolean;
  starts_at: string | null;
  expires_at: string | null;
  days_left: number | null;
  limits: { listings: number; banners: number };
  usage: { listings: number; banners: number };
  remaining: { listings: number; banners: number };
}

export interface VendorSummary extends Vendor {
  role: 'owner' | 'staff';
  plan_state: PlanState;
}

export interface VendorDetail {
  vendor: Vendor;
  plan: Plan;
  listing_counts: Record<string, number>;
  banner_counts: Record<string, number>;
}

export interface VendorListing {
  id: number;
  slug: string;
  title: string;
  summary: string | null;
  description: string | null;
  photo_url?: string | null;
  /** Every photo in display order, cover first. */
  photo_urls?: string[];
  /** The optional video. */
  video_url?: string | null;
  category: { slug: string; name: string } | null;
  locality_id: number | null;
  /** The exact pin (owner and staff only). */
  lat?: number | null;
  lng?: number | null;
  attributes: Record<string, string | number | boolean | string[]>;
  status: ListingStatus;
  review_reason: string | null;
  submitted_at: string | null;
  published_at: string | null;
  has_pending_revision: boolean | null;
  /** Why staff turned down the latest change to this live listing (the live version is unchanged). */
  revision_review_reason?: string | null;
  /** Set while a plan change has paused it. edited = changed while paused, so resuming sends it back for review. */
  paused?: PausedInfo | null;
  flags?: string[];
}

export interface PausedInfo {
  reason: string | null;
  at: string | null;
  edited: boolean;
}

export interface VendorBanner {
  id: number;
  title: string;
  alt_text: string;
  target_url: string;
  placement: string;
  starts_at: string;
  ends_at: string;
  status: BannerStatus;
  review_reason: string | null;
  submitted_at: string | null;
  image_url: string;
  paused?: PausedInfo | null;
  flags?: string[];
  /** A staged edit of a live banner (pending) or one staff sent back (rejected, with review_reason). */
  revision?: BannerRevision;
}

export interface BannerRevision {
  id: number;
  status: 'pending' | 'rejected';
  title: string;
  alt_text: string;
  target_url: string;
  starts_at: string;
  ends_at: string;
  review_reason: string | null;
  submitted_at: string | null;
  image_url: string;
  flags?: string[];
}

export interface CategoryField extends CatalogFilter {
  is_required: boolean;
  /** Where the "Post your ad" page asks for it. */
  step?: 'type' | 'intent' | 'details' | 'price';
  /** Only applies (and is only stored) when another field has one of these values. */
  show_when?: { key: string; in: string[] } | null;
  /** Short unit shown beside the input, e.g. "sq ft". */
  unit?: string | null;
}

export interface PublicBanner {
  id: number;
  title: string;
  alt_text: string;
  target_url: string;
  image_url: string;
  sponsored: boolean;
  advertiser: string;
}

// staff
export interface StaffVendorRow extends Vendor {
  age_hours: number | null;
  plan_state: PlanState;
  next_action: string | null;
}

export interface StaffVendorDetail {
  vendor: Vendor;
  plan: Plan;
  listing_counts: Record<string, number>;
  banner_counts: Record<string, number>;
  profile_flags?: string[];
  can: { review: boolean; suspend: boolean; grant: boolean };
}

export interface QueueItem {
  kind: 'listing' | 'revision';
  id: number;
  listing_id?: number;
  title: string;
  summary: string | null;
  category: string | null;
  photo_url?: string | null;
  /** Every photo in display order, cover first. */
  photo_urls?: string[];
  /** The optional video. */
  video_url?: string | null;
  locality?: string | null;
  attributes?: CatalogAttribute[];
  submitted_at: string | null;
  age_hours: number | null;
  flags: string[];
  vendor: { id: number; name: string; status: VendorStatus; plan_state: PlanState } | null;
  next_action: string;
}

export interface BannerQueueItem extends VendorBanner {
  /** 'revision' = an edit to a LIVE banner: id is the revision's id and `current` is what is live now. */
  kind: 'banner' | 'revision';
  banner_id?: number;
  current?: { title: string; alt_text: string; target_url: string; starts_at: string; ends_at: string; image_url: string; replaces_artwork: boolean };
  vendor: { id: number; name: string; status: VendorStatus; plan_state: PlanState } | null;
  age_hours: number | null;
  slot_conflicts: number[];
  next_action: string | null;
}

export interface EntitlementRow {
  id: number;
  status: string;
  source: string;
  starts_at: string;
  ends_at: string;
  listing_limit: number;
  banner_limit: number;
  reason: string | null;
  granted_by: string | null;
}

// ---- Slice 3/4: sandbox billing and contact reveal --------------------------

export type OrderStatus = 'created' | 'pending' | 'failed' | 'paid';

export interface BillingPlan {
  code: string;
  audience: 'customer' | 'vendor';
  name: string;
  duration_days: number;
  price_paise: number;
  price: string;
  currency: string;
  allowances: { contact_reveals?: number; active_listings?: number; active_banners?: number };
  sandbox: boolean;
}

export interface BillingOrder {
  id: string;
  audience: 'customer' | 'vendor';
  status: OrderStatus;
  plan: string | null;
  amount_paise: number;
  amount: string;
  currency: string;
  provider_order_id: string | null;
  failure_code: string | null;
  paid_at: string | null;
  access_granted: boolean;
  created_at: string | null;
  sandbox: boolean;
}

export interface RenewalPreview {
  extends_existing_expiry: boolean;
  new_window_starts_at: string;
  new_expires_at: string;
}

export interface CustomerBilling {
  /** Null while staff have switched the customer plan off (no new passes can be bought). */
  plan: BillingPlan | null;
  access: {
    state: PlanState;
    starts_at: string | null;
    expires_at: string | null;
    days_left: number | null;
    reveals: { limit: number; used: number; remaining: number };
  };
  renewal: RenewalPreview | null;
  orders: BillingOrder[];
}

export interface VendorBillingSummary {
  /** Null while staff have switched every vendor plan off (nothing can be bought). */
  plan: BillingPlan | null;
  /** Every active vendor plan, so a smaller one can be chosen (a downgrade starts when the current plan ends). */
  plans: BillingPlan[];
  access: Plan;
  renewal: RenewalPreview | null;
  orders: BillingOrder[];
}

export interface RevealedContact {
  listing: { slug: string; title: string };
  business: { name: string };
  contact: { phone: string | null; email: string | null };
  quota: { limit: number; used: number; remaining: number; charged: boolean };
}

export interface ReportReason { code: string; label: string }

export interface StaffReport {
  id: number;
  status: 'open' | 'resolved' | 'dismissed';
  reason_code: string;
  reason: string;
  details: string | null;
  created_at: string | null;
  age_hours: number | null;
  reporter: { id: number; name: string } | null;
  listing: {
    id: number; title: string; slug: string; status: string; category: string | null; category_slug: string | null;
    vendor: { id: number; name: string; status: VendorStatus } | null; open_reports: number;
  } | null;
  handled_at: string | null;
  resolution_note: string | null;
}

export interface VendorPerformance {
  range: { from: string; to: string };
  totals: { views: number; contact_reveals: number };
  views_tracking: { started_on: string | null; range_has_untracked_days: boolean; range_fully_untracked: boolean };
  /** views is null on days before view counting began (not recorded, which is different from zero). */
  by_day: { date: string; views: number | null; contact_reveals: number }[];
  by_listing: { id: number; title: string; status: string; views: number; contact_reveals: number }[];
  notes: { views: string; contact_reveals: string };
}

// ---- Slice 9: plan downgrade -------------------------------------------------

export interface TransitionItem { id: number; title: string; approved_at: string; will_keep: boolean }
export interface TransitionKind { limit: number; live: number; will_pause: number; items: TransitionItem[]; selected: number[] }
export interface PlanTransition {
  starts_at: string;
  ends_at: string;
  from: { listings: number; banners: number };
  to: { listings: number; banners: number };
  needs_choice: boolean;
  selection_saved: boolean;
  listings: TransitionKind;
  banners: TransitionKind;
  fallback: string;
}

// ---- Site visits and offers (Enquiries inbox) --------------------------------

export type EnquiryKind = 'visit' | 'offer' | 'apply';
export type EnquiryStatus = 'new' | 'accepted' | 'declined' | 'closed';
export type TimeSlot = 'morning' | 'afternoon' | 'evening';
export type ExperienceLevel = 'Fresher' | 'Under 1 year' | '1-3 years' | '3-5 years' | '5+ years';
export type Availability = 'Immediate' | 'Within 15 days' | 'Within 1 month' | 'Flexible';

/** A customer's visit request, offer, or job application. Never carries the business's name or contact, nor the customer's. */
export interface Enquiry {
  id: number;
  kind: EnquiryKind;
  status: EnquiryStatus;
  preferred_date: string | null;
  time_slot: TimeSlot | null;
  /** Whole rupees. */
  offer_amount: number | null;
  experience: string | null;
  availability: string | null;
  note: string | null;
  vendor_reply: string | null;
  responded_at: string | null;
  created_at: string;
  listing: { id: number; title: string; slug: string; category_slug: string | null } | null;
}

/** The business's inbox row: the customer by first name only. */
export interface VendorEnquiry extends Enquiry {
  customer: { first_name: string };
}

export interface EnquiryInput {
  kind: EnquiryKind;
  preferred_date?: string;
  time_slot?: TimeSlot;
  offer_amount?: number;
  experience?: ExperienceLevel;
  availability?: Availability;
  note?: string;
}
