import { useState } from 'react';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { listingsApi } from '@/api/listings';
import { roomsApi } from '@/api/rooms';
import type { Listing } from '@/types/models';
import { favoritesApi } from '@/api/favorites';
import { propertyApplicationsApi } from '@/api/propertyApplications';
import { visitRequestsApi } from '@/api/visitRequests';
import { leadsApi } from '@/api/leads';
import { reviewsApi } from '@/api/reviews';
import { conversationsApi } from '@/api/conversations';
import { useAuth } from '@/auth/AuthContext';
import { formatRupees, isVideoUrl } from '@/lib/format';
import { ListingCard } from '@/components/ListingCard';
import { ListingMap } from '@/components/ListingMap';
import { ApiException } from '@/api/client';
import { firstFieldError } from '@/lib/apiErrors';
import { BrandName } from '@/components/BrandName';

export function ListingDetail() {
  const { id } = useParams();
  const { isAuthenticated, user } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const queryClient = useQueryClient();
  const [activePhoto, setActivePhoto] = useState(0);
  const [leadForm, setLeadForm] = useState({ name: '', phone: '', message: '' });
  const [notice, setNotice] = useState<string | null>(null);
  const [shareCopied, setShareCopied] = useState(false);
  const [reviewForm, setReviewForm] = useState({ rating: 5, body: '' });
  const [showVisitPicker, setShowVisitPicker] = useState(false);
  const [preferredVisitAt, setPreferredVisitAt] = useState('');
  const [showMessageForm, setShowMessageForm] = useState(false);
  const [messageBody, setMessageBody] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['listing', id],
    queryFn: () => listingsApi.get(id!),
    enabled: Boolean(id),
  });

  const { data: reviews } = useQuery({
    queryKey: ['reviews', 'listing', id],
    queryFn: () => reviewsApi.list({ review_type: 'listing', listing_id: Number(id) }),
    enabled: Boolean(id),
  });

  const { data: reviewSummary } = useQuery({
    queryKey: ['review-summary', 'listing', id],
    queryFn: () => reviewsApi.summary({ review_type: 'listing', listing_id: Number(id) }),
    enabled: Boolean(id),
  });

  const { data: rooms } = useQuery({
    queryKey: ['rooms', id],
    queryFn: () => roomsApi.list(Number(id)),
    enabled: Boolean(id) && data?.listing.type === 'building',
  });

  const reviewMutation = useMutation({
    mutationFn: () =>
      reviewsApi.create({ review_type: 'listing', listing_id: Number(id), overall_rating: reviewForm.rating, body: reviewForm.body || undefined }),
    onSuccess: () => {
      setNotice('Thanks for the feedback — it will appear once reviewed.');
      setReviewForm({ rating: 5, body: '' });
    },
    onError: (err) => setNotice(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  type ListingDetailData = { listing: Listing; similar: Listing[]; quota: { used: number; allowed: number } | null };

  const favoriteMutation = useMutation({
    mutationFn: () =>
      data?.listing.is_favorite ? favoritesApi.remove(data.listing.id) : favoritesApi.add(data!.listing.id),
    // Instant toggle — don't make the user wait on a round trip to see their own click take effect.
    // Rolled back in onError if the request actually fails.
    onMutate: async () => {
      await queryClient.cancelQueries({ queryKey: ['listing', id] });
      const previous = queryClient.getQueryData<ListingDetailData>(['listing', id]);
      if (previous) {
        queryClient.setQueryData<ListingDetailData>(['listing', id], {
          ...previous,
          listing: { ...previous.listing, is_favorite: !previous.listing.is_favorite },
        });
      }
      return { previous };
    },
    onError: (_err, _vars, context) => {
      if (context?.previous) queryClient.setQueryData(['listing', id], context.previous);
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: ['listing', id] }),
  });

  const messageMutation = useMutation({
    mutationFn: (body: string) => conversationsApi.start(data!.listing.poster.id!, body),
    onSuccess: (conversation) => {
      setShowMessageForm(false);
      setMessageBody('');
      navigate(`/messages/${conversation.id}`);
    },
    onError: (err) => setNotice(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const applyMutation = useMutation({
    mutationFn: () => propertyApplicationsApi.apply(data!.listing.id),
    onSuccess: () => setNotice('Application submitted — track it under "Applications".'),
    onError: (err) => setNotice(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const visitMutation = useMutation({
    mutationFn: () => visitRequestsApi.create(data!.listing.id, preferredVisitAt || undefined),
    onSuccess: () => {
      setNotice(
        preferredVisitAt
          ? `Visit requested for ${new Date(preferredVisitAt).toLocaleString()} — the property manager will confirm.`
          : 'Visit requested — the property manager will confirm a time.'
      );
      setShowVisitPicker(false);
      setPreferredVisitAt('');
    },
    onError: (err) => setNotice(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const leadMutation = useMutation({
    mutationFn: () =>
      leadsApi.create({
        listing_id: data!.listing.id,
        // Falls back to the typed-in field whenever the account itself is missing that
        // detail (e.g. a Google sign-in with no phone on file) — not just for guests.
        name: user?.name || leadForm.name,
        phone: user?.phone || leadForm.phone,
        message: leadForm.message,
      }),
    onSuccess: () => {
      // A guest has no inbox, so the owner follows up by phone; a signed-in user is messaged in-app.
      setNotice(
        isAuthenticated
          ? 'Thanks — the owner will message you here on FlatXHub.'
          : 'Thanks — the owner will be in touch.',
      );
      setLeadForm({ name: '', phone: '', message: '' });
    },
    onError: (err) =>
      setNotice(
        err instanceof ApiException
          ? err.status === 429
            ? 'Too many enquiries. Please try again in a moment.'
            : firstFieldError(err) ?? err.message
          : 'Something went wrong.',
      ),
  });

  if (isLoading) return <div className="mx-auto max-w-6xl px-4 py-12 text-brand-muted">Loading…</div>;
  if (!data) return <div className="mx-auto max-w-6xl px-4 py-12 text-brand-muted">Listing not found.</div>;

  const { listing, similar } = data;

  function requireAuth(action: () => void) {
    if (!isAuthenticated) {
      navigate('/login', { state: { from: location.pathname } });
      return;
    }
    action();
  }

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <div className="grid grid-cols-1 gap-8 lg:grid-cols-[1.6fr_1fr]">
        <div>
          <div className="aspect-video overflow-hidden rounded-2xl bg-brand-charcoal">
            {listing.photos.length > 0 ? (
              isVideoUrl(listing.photos[activePhoto]) ? (
                <video
                  key={listing.photos[activePhoto]}
                  src={listing.photos[activePhoto]}
                  controls
                  className="h-full w-full object-contain bg-black"
                />
              ) : (
                <img src={listing.photos[activePhoto]} alt={listing.title} className="h-full w-full object-contain" />
              )
            ) : (
              <div className="flex h-full items-center justify-center text-brand-muted">No photos</div>
            )}
          </div>
          {listing.photos.length > 1 && (
            <div className="mt-2 flex gap-2 overflow-x-auto">
              {listing.photos.map((photo, i) => (
                <button
                  key={`${photo}-${i}`}
                  onClick={() => setActivePhoto(i)}
                  className={`relative h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 ${
                    i === activePhoto ? 'border-brand-amber' : 'border-transparent'
                  }`}
                >
                  {isVideoUrl(photo) ? (
                    <>
                      <video src={photo} muted playsInline preload="metadata" className="h-full w-full object-cover" />
                      <span className="absolute inset-0 flex items-center justify-center bg-brand-charcoal/30">
                        <svg viewBox="0 0 24 24" fill="white" className="h-5 w-5">
                          <path d="M8 5v14l11-7Z" />
                        </svg>
                      </span>
                    </>
                  ) : (
                    <img src={photo} alt="" className="h-full w-full object-cover" />
                  )}
                </button>
              ))}
            </div>
          )}

          <div className="mt-6">
            <div className="flex items-start justify-between gap-3">
              <div>
                <span className="text-xs font-bold uppercase tracking-wide text-brand-amber-dark">{listing.type_label}</span>
                <h1 className="mt-1 text-2xl font-extrabold text-brand-ink">{listing.title}</h1>
                <p className="text-brand-muted">{listing.locality}, {listing.city}</p>
              </div>
              <button
                onClick={async () => {
                  const url = window.location.href;
                  if (navigator.share) {
                    try {
                      await navigator.share({ title: listing.title, url });
                    } catch {
                      // user cancelled the share sheet — nothing to do
                    }
                  } else {
                    await navigator.clipboard.writeText(url);
                    setShareCopied(true);
                    setTimeout(() => setShareCopied(false), 2000);
                  }
                }}
                className="shrink-0 rounded-lg border border-brand-hairline px-3 py-1.5 text-sm font-semibold text-brand-charcoal-soft hover:bg-brand-canvas"
              >
                {shareCopied ? 'Link copied!' : 'Share'}
              </button>
            </div>

            <div className="mt-4 flex flex-wrap gap-2">
              {listing.tags.map((tag) => (
                <span key={tag} className="rounded-md bg-brand-canvas px-2.5 py-1 text-xs font-medium text-brand-charcoal-soft">
                  {tag}
                </span>
              ))}
            </div>

            {listing.description && <p className="mt-6 whitespace-pre-line text-brand-charcoal-soft">{listing.description}</p>}

            {listing.amenities.length > 0 && (
              <div className="mt-6">
                <h2 className="mb-2 font-bold text-brand-ink">Amenities</h2>
                <div className="flex flex-wrap gap-2">
                  {listing.amenities.map((a) => (
                    <span key={a.id} className="rounded-full border border-brand-hairline px-3 py-1 text-sm text-brand-charcoal-soft">
                      {a.name}
                    </span>
                  ))}
                </div>
              </div>
            )}

            {listing.lat != null && listing.lng != null && (
              <div className="mt-6">
                <h2 className="mb-2 font-bold text-brand-ink">Location</h2>
                <ListingMap lat={listing.lat} lng={listing.lng} title={listing.title} />
              </div>
            )}

            <div className="mt-6">
              <div className="mb-3 flex items-center gap-2">
                <h2 className="font-bold text-brand-ink">Reviews</h2>
                {reviewSummary && reviewSummary.count > 0 && (
                  <span className="text-sm text-brand-muted">
                    <span className="text-brand-amber-dark">{'★'.repeat(Math.round(reviewSummary.average ?? 0))}</span>{' '}
                    {reviewSummary.average} ({reviewSummary.count})
                  </span>
                )}
              </div>

              {reviews && reviews.length === 0 && <p className="text-sm text-brand-muted">No reviews yet.</p>}
              <div className="space-y-3">
                {reviews?.map((r) => (
                  <div key={r.id} className="rounded-xl border border-brand-hairline p-4">
                    <div className="flex items-center justify-between">
                      <span className="font-semibold text-brand-ink">{r.author_name}</span>
                      <span className="text-brand-amber-dark">{'★'.repeat(r.overall_rating)}</span>
                    </div>
                    {r.body && <p className="mt-1 text-sm text-brand-charcoal-soft">{r.body}</p>}
                  </div>
                ))}
              </div>

              {isAuthenticated && (
                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    reviewMutation.mutate();
                  }}
                  className="mt-4 rounded-xl border border-brand-hairline p-4"
                >
                  <p className="mb-2 text-sm font-semibold text-brand-charcoal-soft">Leave a review</p>
                  <select
                    value={reviewForm.rating}
                    onChange={(e) => setReviewForm((f) => ({ ...f, rating: Number(e.target.value) }))}
                    className="mb-2 rounded-lg border border-brand-hairline px-3 py-1.5 text-sm"
                  >
                    {[5, 4, 3, 2, 1].map((n) => (
                      <option key={n} value={n}>
                        {'★'.repeat(n)} ({n})
                      </option>
                    ))}
                  </select>
                  <textarea
                    placeholder="What was your experience like? (optional)"
                    value={reviewForm.body}
                    onChange={(e) => setReviewForm((f) => ({ ...f, body: e.target.value }))}
                    rows={2}
                    className="mb-2 w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                  />
                  <button
                    disabled={reviewMutation.isPending}
                    className="rounded-lg bg-brand-charcoal px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                  >
                    Submit review
                  </button>
                </form>
              )}
            </div>
          </div>
        </div>

        <div className="space-y-4">
          <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
            {listing.type === 'building' ? (
              <div className="space-y-2">
                <p className="mb-1 text-xs font-bold text-brand-charcoal-soft">Rooms</p>
                {rooms?.map((room) => (
                  <div
                    key={room.id}
                    className="flex items-center justify-between rounded-xl border border-brand-hairline bg-brand-canvas p-3"
                  >
                    <div>
                      <p className="text-sm font-bold text-brand-ink">{room.name}</p>
                      <p className="text-xs text-brand-muted">
                        {formatRupees(room.rent)}/month
                        {room.deposit != null ? ` · Deposit ${formatRupees(room.deposit)}` : ''}
                      </p>
                    </div>
                    <span
                      className={`rounded-full px-2 py-0.5 text-[11px] font-bold ${
                        room.is_available ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-amber-soft text-brand-amber-dark'
                      }`}
                    >
                      {room.is_available ? 'Available' : 'Rented'}
                    </span>
                  </div>
                ))}
                {rooms?.length === 0 && <p className="text-sm text-brand-muted">No rooms listed yet.</p>}
              </div>
            ) : listing.type === 'pg' && listing.pg_sharing_options.length > 0 ? (
              <div className="space-y-3">
                {listing.pg_sharing_options.map((opt) => {
                  const deposit = opt.deposit ?? opt.rent * 3;
                  const moveIn = opt.rent + deposit + listing.maintenance;
                  return (
                    <div key={opt.sharing} className="rounded-xl border border-brand-hairline bg-brand-canvas p-3">
                      <p className="text-xs font-bold text-brand-charcoal-soft">
                        {opt.sharing === 1 ? 'Private Room' : `${opt.sharing} Sharing`}
                      </p>
                      <div className="mt-1 flex items-baseline gap-1">
                        <span className="text-lg font-extrabold text-brand-ink">{formatRupees(opt.rent)}</span>
                        <span className="text-xs text-brand-muted">/month</span>
                      </div>
                      <dl className="mt-2 space-y-1 text-xs">
                        <div className="flex justify-between">
                          <dt className="text-brand-muted">Deposit{opt.deposit == null && ' (typical)'}</dt>
                          <dd className="font-semibold text-brand-ink">
                            {opt.deposit == null && '~'}
                            {formatRupees(deposit)}
                          </dd>
                        </div>
                        <div className="flex justify-between border-t border-brand-hairline pt-1">
                          <dt className="font-semibold text-brand-ink">Total move-in</dt>
                          <dd className="font-bold text-brand-ink">{formatRupees(moveIn)}</dd>
                        </div>
                      </dl>
                    </div>
                  );
                })}
              </div>
            ) : (
              <>
                <div className="flex items-baseline gap-1">
                  <span className="text-2xl font-extrabold text-brand-ink">{formatRupees(listing.rent)}</span>
                  <span className="text-sm text-brand-muted">/month</span>
                </div>
                <dl className="mt-4 space-y-2 text-sm">
                  <div className="flex justify-between">
                    <dt className="text-brand-muted">Deposit{listing.deposit_is_estimated && ' (typical)'}</dt>
                    <dd className="font-semibold text-brand-ink">
                      {listing.deposit_is_estimated && '~'}
                      {formatRupees(listing.typical_deposit)}
                    </dd>
                  </div>
                  <div className="flex justify-between">
                    <dt className="text-brand-muted">Maintenance</dt>
                    <dd className="font-semibold text-brand-ink">{formatRupees(listing.maintenance)}</dd>
                  </div>
                  <div className="flex justify-between border-t border-brand-hairline pt-2">
                    <dt className="font-semibold text-brand-ink">Total move-in</dt>
                    <dd className="font-bold text-brand-ink">{formatRupees(listing.move_in_total)}</dd>
                  </div>
                </dl>
              </>
            )}

            <dl className="mt-4 space-y-1.5 border-t border-brand-hairline pt-3 text-xs text-brand-muted">
              {listing.available_from && (
                <div className="flex justify-between">
                  <dt>Available from</dt>
                  <dd>{new Date(listing.available_from).toLocaleDateString()}</dd>
                </div>
              )}
              <div className="flex justify-between">
                <dt>Views</dt>
                <dd>{listing.views ?? 0}</dd>
              </div>
              {listing.metro_distance != null && (
                <div className="flex justify-between">
                  <dt>Nearest metro</dt>
                  <dd>{listing.metro_distance} km</dd>
                </div>
              )}
              {listing.bus_distance != null && (
                <div className="flex justify-between">
                  <dt>Nearest bus stop</dt>
                  <dd>{listing.bus_distance} km</dd>
                </div>
              )}
              {listing.grocery_distance != null && (
                <div className="flex justify-between">
                  <dt>Nearest grocery</dt>
                  <dd>{listing.grocery_distance} km</dd>
                </div>
              )}
              {listing.hospital_distance != null && (
                <div className="flex justify-between">
                  <dt>Nearest hospital</dt>
                  <dd>{listing.hospital_distance} km</dd>
                </div>
              )}
            </dl>

            <div className="mt-5 space-y-2">
              <button
                onClick={() => requireAuth(() => favoriteMutation.mutate())}
                className="w-full rounded-xl border border-brand-hairline py-2.5 text-sm font-bold text-brand-charcoal hover:bg-brand-canvas"
              >
                {listing.is_favorite ? '♥ Saved' : '♡ Save listing'}
              </button>

              {listing.poster.id != null && user?.id !== listing.poster.id && (
                <>
                  {showMessageForm ? (
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        messageMutation.mutate(messageBody);
                      }}
                      className="space-y-2"
                    >
                      <textarea
                        required
                        autoFocus
                        placeholder="Message the owner…"
                        value={messageBody}
                        onChange={(e) => setMessageBody(e.target.value)}
                        rows={3}
                        className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                      />
                      <div className="flex gap-2">
                        <button
                          disabled={messageMutation.isPending}
                          className="flex-1 rounded-xl bg-brand-amber py-2.5 text-sm font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
                        >
                          Send message
                        </button>
                        <button
                          type="button"
                          onClick={() => setShowMessageForm(false)}
                          className="rounded-xl border border-brand-hairline px-4 text-sm font-semibold text-brand-charcoal-soft hover:bg-brand-canvas"
                        >
                          Cancel
                        </button>
                      </div>
                    </form>
                  ) : (
                    <button
                      onClick={() => requireAuth(() => setShowMessageForm(true))}
                      className="w-full rounded-xl bg-brand-amber py-2.5 text-sm font-bold text-white hover:bg-brand-amber-dark"
                    >
                      Message owner
                    </button>
                  )}
                </>
              )}

              <button
                onClick={() => requireAuth(() => applyMutation.mutate())}
                disabled={applyMutation.isPending}
                className="w-full rounded-xl border border-brand-hairline py-2.5 text-sm font-bold text-brand-charcoal hover:bg-brand-canvas disabled:opacity-50"
              >
                Apply to rent
              </button>

              {showVisitPicker ? (
                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    requireAuth(() => visitMutation.mutate());
                  }}
                  className="space-y-2 rounded-xl border border-brand-hairline p-3"
                >
                  <label className="block">
                    <span className="mb-1 block text-xs font-semibold text-brand-charcoal-soft">
                      Preferred date &amp; time (optional)
                    </span>
                    <input
                      type="datetime-local"
                      value={preferredVisitAt}
                      onChange={(e) => setPreferredVisitAt(e.target.value)}
                      min={new Date().toISOString().slice(0, 16)}
                      className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                    />
                  </label>
                  <div className="flex gap-2">
                    <button
                      disabled={visitMutation.isPending}
                      className="flex-1 rounded-xl bg-brand-charcoal py-2.5 text-sm font-bold text-white disabled:opacity-50"
                    >
                      Request visit
                    </button>
                    <button
                      type="button"
                      onClick={() => setShowVisitPicker(false)}
                      className="rounded-xl border border-brand-hairline px-4 text-sm font-semibold text-brand-charcoal-soft hover:bg-brand-canvas"
                    >
                      Cancel
                    </button>
                  </div>
                </form>
              ) : (
                <button
                  onClick={() => requireAuth(() => setShowVisitPicker(true))}
                  className="w-full rounded-xl border border-brand-hairline py-2.5 text-sm font-bold text-brand-charcoal hover:bg-brand-canvas"
                >
                  Schedule a visit
                </button>
              )}
              {notice && <p className="text-center text-sm text-brand-charcoal-soft">{notice}</p>}
            </div>
          </div>

          <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
            <h2 className="mb-3 font-bold text-brand-ink">Express interest</h2>
            <p className="mb-2 text-xs text-brand-muted">
              A lighter option than applying — lets the owner know you're interested without starting a formal
              application.
            </p>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                leadMutation.mutate();
              }}
              className="space-y-2"
            >
              {!user?.name && (
                <input
                  required
                  placeholder="Your name"
                  value={leadForm.name}
                  onChange={(e) => setLeadForm((prev) => ({ ...prev, name: e.target.value }))}
                  className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                />
              )}
              {!isAuthenticated && (
                <input
                  required
                  placeholder="Phone number"
                  value={leadForm.phone}
                  onChange={(e) => setLeadForm((prev) => ({ ...prev, phone: e.target.value }))}
                  className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                />
              )}
              {isAuthenticated && (
                <p className="text-xs text-brand-muted">
                  No phone needed — the owner will message you here on <BrandName />.
                </p>
              )}
                <textarea
                  placeholder="Message (optional)"
                  value={leadForm.message}
                  onChange={(e) => setLeadForm((prev) => ({ ...prev, message: e.target.value }))}
                  className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                  rows={3}
                />
              <button
                disabled={leadMutation.isPending}
                className="w-full rounded-xl bg-brand-charcoal py-2.5 text-sm font-bold text-white disabled:opacity-50"
              >
                Send interest
              </button>
            </form>
          </div>
        </div>
      </div>

      {similar.length > 0 && (
        <div className="mt-12">
          <h2 className="mb-4 text-xl font-bold text-brand-ink">Similar listings nearby</h2>
          <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {similar.map((s) => (
              <ListingCard key={s.id} listing={s} />
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
