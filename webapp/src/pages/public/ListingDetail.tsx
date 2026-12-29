import { useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, CalendarCheck, ChevronRight, Heart, House, MapPin, MessageCircle, Share2 } from 'lucide-react';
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
import { PropertyPhoto } from '@/components/listing/PropertyPhoto';
import { MakeOffer, ReportAd, SafetyTips, useRecentlyViewed } from '@/components/listing/ListingTrust';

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

  const recentlyViewed = useRecentlyViewed(data?.listing);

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
    onSettled: () => Promise.all([queryClient.invalidateQueries({ queryKey: ['listing', id] }), queryClient.invalidateQueries({ queryKey: ['favorites'] })]),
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
          ? 'Thanks — the owner will message you here on Domlur.com.'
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

  const card = 'rounded-2xl border border-brand-hairline bg-brand-surface p-5';
  const outline = 'w-full rounded-xl border border-brand-hairline py-2.5 text-sm font-bold text-brand-charcoal hover:bg-brand-canvas disabled:opacity-50';
  const share = async () => {
    const url = window.location.href;
    if (navigator.share) { try { await navigator.share({ title: listing.title, url }); } catch { /* cancelled */ } return; }
    try { await navigator.clipboard.writeText(url); setShareCopied(true); setTimeout(() => setShareCopied(false), 2000); } catch { /* clipboard blocked */ }
  };
  const isOwner = listing.poster.id != null && user?.id === listing.poster.id;
  const canContact = listing.poster.id != null && !isOwner;
  const chips = [listing.type_label, listing.bhk ? `${listing.bhk} BHK` : null, listing.furnishing_label,
    { male: 'For men', female: 'For women', any: null }[listing.gender_preference]].filter(Boolean) as string[];
  const current = listing.photos[activePhoto];
  const facts = ([
    ['Type', listing.type_label],
    ['BHK', listing.bhk ? `${listing.bhk} BHK` : null],
    ['Furnishing', listing.furnishing_label],
    ['Suitable for', { male: 'Men', female: 'Women', any: 'Anyone' }[listing.gender_preference]],
    ['Preferred tenant', listing.preferred_tenant],
    ['Meals', listing.meals_included == null ? null : listing.meals_included ? 'Included' : 'Not included'],
    ['Spots', listing.spots > 1 ? String(listing.spots) : null],
    ['Available from', listing.available_from ? new Date(listing.available_from).toLocaleDateString() : null],
    ['Nearest metro', listing.metro_distance != null ? `${listing.metro_distance} km` : null],
    ['Nearest bus stop', listing.bus_distance != null ? `${listing.bus_distance} km` : null],
    ['Nearest grocery', listing.grocery_distance != null ? `${listing.grocery_distance} km` : null],
    ['Nearest hospital', listing.hospital_distance != null ? `${listing.hospital_distance} km` : null],
    ['Views', String(listing.views ?? 0)],
  ] as const).filter(([, v]) => v);

  return (
    <div className="mx-auto max-w-7xl px-4 pb-24 pt-4 sm:px-6 lg:px-8">
      <button type="button" onClick={() => (window.history.length > 1 ? navigate(-1) : navigate('/browse'))}
        className="inline-flex items-center gap-2 rounded-full border border-brand-hairline bg-brand-surface px-4 py-2 text-sm font-semibold text-brand-ink shadow-sm hover:bg-brand-canvas">
        <ArrowLeft size={16} aria-hidden /> Back
      </button>
      <nav aria-label="Breadcrumb" className="mt-3 flex flex-wrap items-center gap-1.5 text-sm text-brand-muted">
        <Link to="/" className="hover:underline">Home</Link><ChevronRight size={14} aria-hidden />
        <Link to="/browse" className="hover:underline">Properties</Link><ChevronRight size={14} aria-hidden />
        <Link to={`/browse?type=${listing.type}`} className="hover:underline">{listing.type_label}</Link>
        {listing.locality && <><ChevronRight size={14} aria-hidden /><span aria-current="page" className="text-brand-ink">{listing.locality}</span></>}
      </nav>

      <div className="mt-4 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
        {/* Photos first, then one price card (after the photos on phones, a sticky right column on desktop), then details. */}
        <section aria-label="Photos" className="min-w-0 lg:col-start-1 lg:row-start-1">
          <div className="relative aspect-[16/10] overflow-hidden rounded-2xl bg-gradient-to-br from-brand-navy-soft to-brand-amber-soft">
            {current ? (isVideoUrl(current)
              ? <video key={current} src={current} controls className="h-full w-full bg-black object-contain" />
              : <PropertyPhoto src={current} alt={listing.title} protectedPreview={listing.status !== 'approved'} className="h-full w-full object-cover" />)
              : <div className="grid h-full place-items-center text-brand-navy"><House size={72} strokeWidth={1.3} aria-hidden className="opacity-70" /><span className="sr-only">No photos yet</span></div>}
            {listing.photos.length > 0 && <span className="absolute bottom-3 right-3 rounded-full bg-slate-950/70 px-2.5 py-1 text-xs font-semibold text-white">{activePhoto + 1}/{listing.photos.length}</span>}
          </div>
          {listing.photos.length > 1 && (
            <div className="mt-2 flex gap-2 overflow-x-auto">
              {listing.photos.map((photo, i) => (
                <button key={`${photo}-${i}`} onClick={() => setActivePhoto(i)} aria-label={`Show photo ${i + 1}`}
                  className={`relative h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 ${i === activePhoto ? 'border-brand-amber' : 'border-transparent'}`}>
                  {isVideoUrl(photo) ? <video src={photo} muted playsInline preload="metadata" className="h-full w-full object-cover" /> : <PropertyPhoto src={photo} alt="" protectedPreview={listing.status !== 'approved'} className="h-full w-full object-cover" />}
                </button>
              ))}
            </div>
          )}
        </section>

        {/* The wrapper fills the photo and details rows, so the sticky card stops there instead of sliding over the
            sections below (a grid item's sticky range is otherwise the whole grid). */}
        <div className="lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:self-stretch">
        <aside aria-label="Price and contact" className="space-y-4 lg:sticky lg:top-44">
          <div className={`${card} shadow-sm`}>
            <p className="text-3xl font-extrabold text-brand-ink">{formatRupees(listing.rent)}<span className="text-lg font-bold"> / month</span></p>
            <h1 className="mt-2 text-2xl font-extrabold leading-snug text-brand-ink">{listing.title}</h1>
            <p className="mt-1 text-sm text-brand-muted">
              {[listing.locality, listing.city].filter(Boolean).join(', ')} · {listing.recency_label}
              {listing.available_from && ` · Available from ${new Date(listing.available_from).toLocaleDateString()}`}
            </p>
            <p className="mt-0.5 text-xs font-semibold uppercase tracking-wide text-brand-muted">Ad ID {listing.id}</p>
            {chips.length > 0 && <ul className="mt-4 flex flex-wrap gap-2">{chips.map((c) => <li key={c} className="rounded-full bg-brand-navy-soft px-3 py-1 text-sm font-medium text-brand-navy">{c}</li>)}</ul>}

            <div className="mt-5 space-y-2">
              {showVisitPicker ? (
                <form onSubmit={(e) => { e.preventDefault(); requireAuth(() => visitMutation.mutate()); }} className="space-y-2 rounded-xl border border-brand-hairline p-3">
                  <label className="block">
                    <span className="mb-1 block text-xs font-semibold text-brand-charcoal-soft">Preferred date &amp; time (optional)</span>
                    <input type="datetime-local" value={preferredVisitAt} onChange={(e) => setPreferredVisitAt(e.target.value)}
                      min={new Date().toISOString().slice(0, 16)} className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm" />
                  </label>
                  <div className="flex gap-2">
                    <button disabled={visitMutation.isPending} className="flex-1 rounded-xl bg-brand-amber py-2.5 text-sm font-bold text-white disabled:opacity-50">Request visit</button>
                    <button type="button" onClick={() => setShowVisitPicker(false)} className="rounded-xl border border-brand-hairline px-4 text-sm font-semibold text-brand-charcoal-soft hover:bg-brand-canvas">Cancel</button>
                  </div>
                </form>
              ) : (
                <button onClick={() => requireAuth(() => setShowVisitPicker(true))}
                  className="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-amber py-3 text-base font-bold text-white shadow-sm hover:bg-brand-amber-dark">
                  <CalendarCheck size={18} aria-hidden /> Schedule a visit
                </button>
              )}

              {canContact && (showMessageForm ? (
                <form onSubmit={(e) => { e.preventDefault(); messageMutation.mutate(messageBody); }} className="space-y-2">
                  <textarea required autoFocus placeholder="Message the owner…" value={messageBody} onChange={(e) => setMessageBody(e.target.value)} rows={3} className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm" />
                  <div className="flex gap-2">
                    <button disabled={messageMutation.isPending} className="flex-1 rounded-xl bg-brand-navy py-2.5 text-sm font-bold text-white disabled:opacity-50">Send message</button>
                    <button type="button" onClick={() => setShowMessageForm(false)} className="rounded-xl border border-brand-hairline px-4 text-sm font-semibold text-brand-charcoal-soft hover:bg-brand-canvas">Cancel</button>
                  </div>
                </form>
              ) : (
                <button onClick={() => requireAuth(() => setShowMessageForm(true))} className="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-navy py-2.5 text-sm font-bold text-white hover:bg-brand-navy-dark">
                  <MessageCircle size={17} aria-hidden /> Message owner
                </button>
              ))}
              {canContact && <MakeOffer listing={listing} requireAuth={requireAuth} />}
              <button onClick={() => requireAuth(() => applyMutation.mutate())} disabled={applyMutation.isPending} className={outline}>Apply to rent</button>
              {notice && <p role="status" className="text-center text-sm text-brand-charcoal-soft">{notice}</p>}
            </div>

            <div className="mt-4 flex items-center justify-between border-t border-brand-hairline pt-3 text-sm font-semibold">
              <button type="button" onClick={() => requireAuth(() => favoriteMutation.mutate())} aria-pressed={listing.is_favorite} className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 hover:bg-brand-canvas">
                <Heart size={17} aria-hidden className={listing.is_favorite ? 'fill-brand-navy text-brand-navy' : ''} /> {listing.is_favorite ? 'Saved' : 'Save'}
              </button>
              <button type="button" onClick={share} className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 hover:bg-brand-canvas">
                <Share2 size={17} aria-hidden /> {shareCopied ? 'Link copied!' : 'Share'}
              </button>
              {!isOwner && <ReportAd listingId={listing.id} requireAuth={requireAuth} />}
            </div>
          </div>

          <div className={card}>
            <h2 className="mb-3 font-bold text-brand-ink">Price breakdown</h2>
            {listing.type === 'building' ? (
              <div className="space-y-2">
                {rooms?.map((room) => (
                  <div key={room.id} className="flex items-center justify-between rounded-xl border border-brand-hairline bg-brand-canvas p-3">
                    <div>
                      <p className="text-sm font-bold text-brand-ink">{room.name}</p>
                      <p className="text-xs text-brand-muted">{formatRupees(room.rent)}/month{room.deposit != null ? ` · Deposit ${formatRupees(room.deposit)}` : ''}</p>
                    </div>
                    <span className={`rounded-full px-2 py-0.5 text-[11px] font-bold ${room.is_available ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-amber-soft text-brand-amber-dark'}`}>{room.is_available ? 'Available' : 'Rented'}</span>
                  </div>
                ))}
                {rooms?.length === 0 && <p className="text-sm text-brand-muted">No rooms listed yet.</p>}
              </div>
            ) : listing.type === 'pg' && listing.pg_sharing_options.length > 0 ? (
              <div className="space-y-3">
                {listing.pg_sharing_options.map((opt) => {
                  const deposit = opt.deposit ?? opt.rent * 3;
                  return (
                    <div key={opt.sharing} className="rounded-xl border border-brand-hairline bg-brand-canvas p-3">
                      <p className="text-xs font-bold text-brand-charcoal-soft">{opt.sharing === 1 ? 'Private Room' : `${opt.sharing} Sharing`}</p>
                      <p className="mt-1"><span className="text-lg font-extrabold text-brand-ink">{formatRupees(opt.rent)}</span><span className="text-xs text-brand-muted">/month</span></p>
                      <dl className="mt-2 space-y-1 text-xs">
                        <div className="flex justify-between"><dt className="text-brand-muted">Deposit{opt.deposit == null && ' (typical)'}</dt><dd className="font-semibold text-brand-ink">{opt.deposit == null && '~'}{formatRupees(deposit)}</dd></div>
                        <div className="flex justify-between border-t border-brand-hairline pt-1"><dt className="font-semibold text-brand-ink">Total move-in</dt><dd className="font-bold text-brand-ink">{formatRupees(opt.rent + deposit + listing.maintenance)}</dd></div>
                      </dl>
                    </div>
                  );
                })}
              </div>
            ) : (
              <dl className="space-y-2 text-sm">
                <div className="flex justify-between"><dt className="text-brand-muted">Rent</dt><dd className="font-semibold text-brand-ink">{formatRupees(listing.rent)}</dd></div>
                <div className="flex justify-between"><dt className="text-brand-muted">Deposit{listing.deposit_is_estimated && ' (typical)'}</dt><dd className="font-semibold text-brand-ink">{listing.deposit_is_estimated && '~'}{formatRupees(listing.typical_deposit)}</dd></div>
                <div className="flex justify-between"><dt className="text-brand-muted">Maintenance</dt><dd className="font-semibold text-brand-ink">{formatRupees(listing.maintenance)}</dd></div>
                <div className="flex justify-between border-t border-brand-hairline pt-2"><dt className="font-semibold text-brand-ink">Total move-in</dt><dd className="font-bold text-brand-ink">{formatRupees(listing.move_in_total)}</dd></div>
              </dl>
            )}
          </div>

          <div className={card}>
            <h2 className="mb-1 font-bold text-brand-ink">Express interest</h2>
            <p className="mb-2 text-xs text-brand-muted">A lighter option than applying: lets the owner know you're interested without starting a formal application.</p>
            <form onSubmit={(e) => { e.preventDefault(); leadMutation.mutate(); }} className="space-y-2">
              {!user?.name && <input required placeholder="Your name" value={leadForm.name} onChange={(e) => setLeadForm((prev) => ({ ...prev, name: e.target.value }))} className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm" />}
              {!isAuthenticated && <input required placeholder="Phone number" value={leadForm.phone} onChange={(e) => setLeadForm((prev) => ({ ...prev, phone: e.target.value }))} className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm" />}
              {isAuthenticated && <p className="text-xs text-brand-muted">No phone needed. The owner will message you here on <BrandName />.</p>}
              <textarea placeholder="Message (optional)" value={leadForm.message} onChange={(e) => setLeadForm((prev) => ({ ...prev, message: e.target.value }))} className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm" rows={3} />
              <button disabled={leadMutation.isPending} className="w-full rounded-xl bg-brand-charcoal py-2.5 text-sm font-bold text-white disabled:opacity-50">Send interest</button>
            </form>
          </div>
        </aside>
        </div>

        <article className="min-w-0 space-y-6 lg:col-start-1 lg:row-start-2">
          <section aria-labelledby="details-h" className={card}>
            <h2 id="details-h" className="text-xl font-extrabold text-brand-ink">Details</h2>
            <dl className="mt-4 grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-3">
              {facts.map(([label, v]) => <div key={label}><dt className="text-xs text-brand-muted">{label}</dt><dd className="font-semibold text-brand-ink">{v}</dd></div>)}
            </dl>
            {listing.tags.length > 0 && <div className="mt-4 flex flex-wrap gap-2">{listing.tags.map((tag) => <span key={tag} className="rounded-md bg-brand-canvas px-2.5 py-1 text-xs font-medium text-brand-charcoal-soft">{tag}</span>)}</div>}
          </section>

          {listing.description && (
            <section aria-labelledby="desc-h" className={card}>
              <h2 id="desc-h" className="text-xl font-extrabold text-brand-ink">Description</h2>
              <p className="mt-3 whitespace-pre-line leading-relaxed text-brand-charcoal-soft">{listing.description}</p>
            </section>
          )}

          <section aria-labelledby="amen-h" className={card}>
            <h2 id="amen-h" className="text-xl font-extrabold text-brand-ink">Amenities</h2>
            {listing.amenities.length > 0
              ? <div className="mt-3 flex flex-wrap gap-2">{listing.amenities.map((a) => <span key={a.id} className="rounded-full border border-brand-hairline px-3 py-1 text-sm text-brand-charcoal-soft">{a.name}</span>)}</div>
              : <p className="mt-3 text-sm text-brand-muted">The owner has not listed amenities.</p>}
          </section>

          <section aria-labelledby="loc-h" className={card}>
            <h2 id="loc-h" className="text-xl font-extrabold text-brand-ink">Location</h2>
            <p className="mt-3 flex items-center gap-2 font-semibold text-brand-ink"><MapPin size={18} aria-hidden /> {[listing.locality, listing.city].filter(Boolean).join(', ')}</p>
            {listing.lat != null && listing.lng != null
              ? <div className="mt-3"><ListingMap lat={listing.lat} lng={listing.lng} title={listing.title} /></div>
              : <p className="mt-1 text-sm text-brand-muted">The owner shares the exact address when you contact them.</p>}
          </section>

          <section aria-labelledby="reviews-h" className={card}>
            <div className="flex items-center gap-2">
              <h2 id="reviews-h" className="text-xl font-extrabold text-brand-ink">Reviews</h2>
              {reviewSummary && reviewSummary.count > 0 && (
                <span className="text-sm text-brand-muted"><span className="text-brand-amber-dark">{'★'.repeat(Math.round(reviewSummary.average ?? 0))}</span> {reviewSummary.average} ({reviewSummary.count})</span>
              )}
            </div>
            {reviews && reviews.length === 0 && <p className="mt-3 text-sm text-brand-muted">No reviews yet.</p>}
            <div className="mt-3 space-y-3">
              {reviews?.map((r) => (
                <div key={r.id} className="rounded-xl border border-brand-hairline p-4">
                  <div className="flex items-center justify-between"><span className="font-semibold text-brand-ink">{r.author_name}</span><span className="text-brand-amber-dark">{'★'.repeat(r.overall_rating)}</span></div>
                  {r.body && <p className="mt-1 text-sm text-brand-charcoal-soft">{r.body}</p>}
                </div>
              ))}
            </div>
            {isAuthenticated && (
              <form onSubmit={(e) => { e.preventDefault(); reviewMutation.mutate(); }} className="mt-4 rounded-xl border border-brand-hairline p-4">
                <p className="mb-2 text-sm font-semibold text-brand-charcoal-soft">Leave a review</p>
                <select value={reviewForm.rating} onChange={(e) => setReviewForm((f) => ({ ...f, rating: Number(e.target.value) }))} aria-label="Rating" className="mb-2 rounded-lg border border-brand-hairline px-3 py-1.5 text-sm">
                  {[5, 4, 3, 2, 1].map((n) => <option key={n} value={n}>{'★'.repeat(n)} ({n})</option>)}
                </select>
                <textarea placeholder="What was your experience like? (optional)" value={reviewForm.body} onChange={(e) => setReviewForm((f) => ({ ...f, body: e.target.value }))} rows={2} className="mb-2 w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm" />
                <button disabled={reviewMutation.isPending} className="rounded-lg bg-brand-charcoal px-4 py-2 text-sm font-bold text-white disabled:opacity-50">Submit review</button>
              </form>
            )}
          </section>

          <SafetyTips />
        </article>

        {similar.length > 0 && (
          <section aria-labelledby="similar-h" className="lg:col-span-2 lg:row-start-3">
            <h2 id="similar-h" className="mb-4 text-xl font-extrabold text-brand-ink">Similar listings nearby</h2>
            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">{similar.map((s) => <ListingCard key={s.id} listing={s} />)}</div>
          </section>
        )}
        {recentlyViewed.length > 0 && (
          <section aria-labelledby="recent-h" className="lg:col-span-2 lg:row-start-4">
            <h2 id="recent-h" className="mb-4 text-xl font-extrabold text-brand-ink">Recently viewed</h2>
            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">{recentlyViewed.map((s) => <ListingCard key={s.id} listing={s} />)}</div>
          </section>
        )}
      </div>
    </div>
  );
}
