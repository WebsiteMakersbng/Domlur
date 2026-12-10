import { createElement, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Building2, Check, CheckCircle2, MapPin, Pencil } from 'lucide-react';
import { vendorApi } from '@/api/vendor';
import { marketplaceApi } from '@/api/marketplace';
import { referenceApi } from '@/api/reference';
import { PhotoGalleryField } from '@/components/listing/PhotoGalleryField';
import { FieldInput } from '@/components/post/FieldInput';
import { Notice } from '@/components/marketplace/ui';
import { ErrorState, SkeletonGrid } from '@/components/directory/states';
import { categoryIcon } from '@/lib/categoryIcons';
import { errText } from '@/lib/marketplaceFormat';
import { galleryPayload, revokePreviews, videoPayload, type GalleryItem, type VideoChoice } from '@/lib/photoGallery';
import { VideoField } from '@/components/listing/VideoField';
import { ListingPinPicker, type Pin } from '@/components/listing/ListingPinPicker';
import { fieldApplies, isAsked, missing, priceLabel, pruneHidden, type AttrValue, type AttrValues } from '@/lib/postFields';
import type { CategoryField, VendorSummary } from '@/types/marketplace';

const STEPS = ['Category', 'Details', 'Price', 'Photos', 'Location', 'Business', 'Review'] as const;
const DRAFT_KEY = 'domlur.post.draft';
const TITLE_MIN = 10;
const TITLE_MAX = 70;
const DESC_MAX = 4096;

type Draft = { step: number; vendorId: number | null; category: string; attrs: AttrValues; title: string; summary: string; description: string; localityId: number | null; pin: Pin | null };
const EMPTY: Draft = { step: 0, vendorId: null, category: '', attrs: {}, title: '', summary: '', description: '', localityId: null, pin: null };

// Progress lives in this browser only, as a convenience; nothing is saved on the server until the ad is posted.
function readDraft(): Draft {
  try {
    const raw = localStorage.getItem(DRAFT_KEY);
    return raw ? { ...EMPTY, ...(JSON.parse(raw) as Partial<Draft>) } : EMPTY;
  } catch { return EMPTY; }
}
function writeDraft(d: Draft | null) {
  try { if (d) localStorage.setItem(DRAFT_KEY, JSON.stringify(d)); else localStorage.removeItem(DRAFT_KEY); } catch { /* storage unavailable */ }
}

const textInput = 'w-full rounded-xl border border-brand-hairline bg-brand-surface px-3.5 py-2.5 text-base text-brand-ink focus:border-brand-navy focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 sm:text-sm';
const primary = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-navy px-6 text-sm font-bold text-white hover:bg-brand-navy-dark disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';
const ghost = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-brand-hairline bg-brand-surface px-5 text-sm font-bold text-brand-ink hover:bg-brand-canvas disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';

/** The step-by-step "Post your ad" page for businesses: category, details, price, photos, location, business, review. */
export function PostAd() {
  const businesses = useQuery({ queryKey: ['vendor', 'businesses'], queryFn: vendorApi.businesses });

  return (
    <div className="mx-auto max-w-3xl px-4 py-6 sm:py-10">
      <div className="mb-5 flex items-center justify-between gap-3">
        <h1 className="text-2xl font-extrabold text-brand-ink sm:text-3xl">Post your ad</h1>
        <Link to="/vendor/services" className="text-sm font-semibold text-brand-navy hover:underline">My services</Link>
      </div>
      {businesses.isLoading ? <SkeletonGrid count={1} />
        : businesses.error ? <ErrorState error={businesses.error} onRetry={() => businesses.refetch()} />
        : (businesses.data ?? []).length === 0 ? <NeedBusiness />
        : <Wizard businesses={businesses.data!} />}
    </div>
  );
}

function NeedBusiness() {
  return (
    <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-6 text-center shadow-sm sm:p-10">
      <Building2 size={40} aria-hidden className="mx-auto text-brand-navy" />
      <h2 className="mt-3 text-xl font-extrabold text-brand-ink">First, add your business</h2>
      <p className="mx-auto mt-2 max-w-md text-sm text-brand-muted">
        Ads on Domlur.com come from verified local businesses. Tell us about yours once; then you can post as many ads as your plan allows.
      </p>
      <Link to="/vendor/onboard" className={`${primary} mt-5`}>Add my business</Link>
    </div>
  );
}

function Wizard({ businesses }: { businesses: VendorSummary[] }) {
  const qc = useQueryClient();
  const [d, setD] = useState<Draft>(() => {
    const saved = readDraft();
    return { ...saved, vendorId: businesses.some((b) => b.id === saved.vendorId) ? saved.vendorId : businesses[0].id };
  });
  const [photos, setPhotos] = useState<GalleryItem[]>([]);
  const [photoErrors, setPhotoErrors] = useState<string[]>([]);
  const [video, setVideo] = useState<VideoChoice>({ kind: 'none' });
  // The Review step still shows the previews after the Photos step closes, so free them only when the page goes.
  const photosRef = useRef(photos);
  const videoRef = useRef(video);
  useEffect(() => { photosRef.current = photos; videoRef.current = video; }, [photos, video]);
  useEffect(() => () => {
    revokePreviews(photosRef.current);
    if (videoRef.current.kind === 'new') URL.revokeObjectURL(videoRef.current.src);
  }, []);
  const [showErrors, setShowErrors] = useState(false);
  const [done, setDone] = useState<{ submitted: boolean; note: string | null } | null>(null);

  const vendor = businesses.find((b) => b.id === d.vendorId) ?? businesses[0];
  const categories = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories });
  const fieldsQuery = useQuery({ queryKey: ['vendor', 'fields', d.category], queryFn: () => vendorApi.categoryFields(d.category), enabled: !!d.category });
  const localities = useQuery({ queryKey: ['localities'], queryFn: () => referenceApi.localities() });
  const fields = useMemo(() => fieldsQuery.data?.fields ?? [], [fieldsQuery.data]);
  const category = categories.data?.find((c) => c.slug === d.category);

  useEffect(() => { if (!done) writeDraft(d); }, [d, done]);
  useEffect(() => {
    window.scrollTo({ top: 0 });
    // On a phone the step bar scrolls sideways; keep the current step in view.
    document.querySelector('[aria-label="Steps"] [aria-current="step"]')?.scrollIntoView({ block: 'nearest', inline: 'center' });
  }, [d.step]);

  const update = (patch: Partial<Draft>) => setD((prev) => ({ ...prev, ...patch }));
  const setAttr = (key: string, value: AttrValue | undefined) => setD((prev) => {
    const next = { ...prev.attrs };
    if (value === undefined) delete next[key]; else next[key] = value;
    return { ...prev, attrs: pruneHidden(fields, next) };
  });

  const shown = (step: CategoryField['step']) => fields.filter((f) => (f.step ?? 'details') === step && fieldApplies(f, d.attrs));
  const typeFields = shown('type');
  const intentFields = shown('intent');
  const detailFields = shown('details');
  const priceFields = shown('price');

  const businessLocality = vendor.locality;
  const cityId = localities.data?.find((l) => l.id === businessLocality?.id)?.city_id;
  const cityLocalities = (localities.data ?? []).filter((l) => cityId === undefined || l.city_id === cityId);
  const localityId = d.localityId ?? businessLocality?.id ?? null;

  // What still blocks each step; Next shows these instead of silently refusing.
  const problems = (step: number): string[] => {
    switch (step) {
      case 0: return !d.category ? ['Choose a category'] : fieldsQuery.isLoading ? ['Loading this category…'] : missing([...typeFields, ...intentFields], d.attrs).map((l) => `Choose ${l.toLowerCase()}`);
      case 1: return [
        ...missing(detailFields, d.attrs).map((l) => `${l} is required`),
        ...(d.title.trim().length < TITLE_MIN ? [`Ad title needs at least ${TITLE_MIN} characters`] : []),
        ...(!d.description.trim() ? ['Description is required'] : []),
      ];
      case 2: return missing(priceFields, d.attrs).map((l) => `${priceLabel(priceFields.find((f) => f.label === l)!, d.attrs)} is required`);
      case 3: return [...(photos.length === 0 ? ['Add at least one photo'] : [])];
      case 4: return !localityId ? ['Choose the area'] : [];
      default: return [];
    }
  };
  const firstBlocked = STEPS.findIndex((_, i) => i < 5 && problems(i).length > 0);
  const go = (step: number) => { setShowErrors(false); update({ step }); };
  const next = () => {
    if (problems(d.step).length) { setShowErrors(true); return; }
    go(d.step + 1);
  };

  const canPublish = vendor.status === 'verified' && vendor.plan_state === 'active';
  const post = useMutation({
    mutationFn: async (andSubmit: boolean) => {
      const gallery = galleryPayload(photos, 0);
      const listing = await vendorApi.createListing(vendor.id, {
        category: d.category, title: d.title.trim(), summary: d.summary.trim() || null, description: d.description.trim(),
        locality_id: localityId, attributes: pruneHidden(fields, d.attrs),
        ...(d.pin ? { lat: d.pin.lat, lng: d.pin.lng } : {}),
      }, { photos: gallery.files, ...videoPayload(video, false) });
      if (!andSubmit) return { submitted: false, note: null };
      try {
        await vendorApi.submitListing(vendor.id, listing.id);
        return { submitted: true, note: null };
      } catch (e) {
        return { submitted: false, note: errText(e) };
      }
    },
    onSuccess: async (result) => {
      writeDraft(null);
      revokePreviews(photos);
      if (video.kind === 'new') URL.revokeObjectURL(video.src);
      setDone(result);
      await qc.invalidateQueries({ queryKey: ['vendor'] });
    },
  });

  if (done) {
    return (
      <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-6 text-center shadow-sm sm:p-10" role="status">
        <CheckCircle2 size={44} aria-hidden className="mx-auto text-brand-success" />
        <h2 className="mt-3 text-xl font-extrabold text-brand-ink">{done.submitted ? 'Your ad is sent for review' : 'Your ad is saved as a draft'}</h2>
        <p className="mx-auto mt-2 max-w-md text-sm text-brand-muted">
          {done.submitted ? 'Our team checks every ad, usually within a day. We will let you know when it is live.'
            : done.note ? `It could not be sent for review yet: ${done.note}` : 'Only you can see it. Send it for review from My services when you are ready.'}
        </p>
        <div className="mt-5 flex flex-wrap justify-center gap-3">
          <Link to="/vendor/services" className={primary}>Go to My services</Link>
          <button type="button" className={ghost} onClick={() => { setDone(null); setPhotos([]); setVideo({ kind: 'none' }); setD({ ...EMPTY, vendorId: vendor.id }); }}>Post another ad</button>
        </div>
      </div>
    );
  }

  const errors = showErrors ? problems(d.step) : [];
  const isJob = d.category === 'jobs';
  const stepTitle = ['What are you posting?', 'Include some details', isJob ? 'Set monthly salary' : 'Set a price', 'Add photos and video', 'Where is it?', 'Your business and contact', 'Review your ad'][d.step];

  return (
    <div className="overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface shadow-sm">
      <ol className="flex gap-1 overflow-x-auto border-b border-brand-hairline bg-brand-canvas px-3 py-3 [scrollbar-width:none] sm:justify-between sm:px-5 [&::-webkit-scrollbar]:hidden" aria-label="Steps">
        {STEPS.map((name, i) => {
          const stepLabel = isJob && i === 2 ? 'Salary' : name;
          const reachable = i <= d.step || (firstBlocked === -1 || i <= firstBlocked);
          const state = i === d.step ? 'current' : i < d.step ? 'done' : 'todo';
          return (
            <li key={name} className="shrink-0">
              <button type="button" disabled={!reachable || i === d.step} onClick={() => go(i)} aria-current={state === 'current' ? 'step' : undefined}
                className="flex flex-col items-center gap-1 rounded-lg px-1.5 py-0.5 text-xs font-semibold text-brand-muted enabled:hover:text-brand-navy disabled:cursor-default aria-[current=step]:text-brand-navy">
                <span className={`grid h-8 w-8 place-items-center rounded-full text-sm font-bold ${state === 'current' ? 'bg-brand-navy text-white' : state === 'done' ? 'bg-brand-navy-soft text-brand-navy' : 'border border-brand-hairline bg-brand-surface'}`}>
                  {state === 'done' ? <Check size={15} aria-hidden /> : i + 1}
                </span>
                {stepLabel}
              </button>
            </li>
          );
        })}
      </ol>

      <div className="space-y-6 p-5 sm:p-7">
        <h2 className="text-xl font-extrabold text-brand-ink">{stepTitle}</h2>

        {d.step === 0 && (
          !d.category ? (
            categories.isLoading ? <SkeletonGrid count={1} /> : categories.error ? <ErrorState error={categories.error} onRetry={() => categories.refetch()} /> : (
              <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Categories">
                {(categories.data ?? []).map((c) => (
                  <li key={c.slug}>
                    <button type="button" onClick={() => update({ category: c.slug, attrs: {} })}
                      className="flex h-full w-full items-center gap-3 rounded-xl border border-brand-hairline bg-brand-surface p-3.5 text-left text-sm font-bold text-brand-ink hover:border-brand-navy/50 hover:bg-brand-canvas focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-navy">
                      <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-brand-navy-soft text-brand-navy">{createElement(categoryIcon(c.icon), { size: 20, 'aria-hidden': true })}</span>
                      {c.name}
                    </button>
                  </li>
                ))}
              </ul>
            )
          ) : (
            <div className="space-y-6">
              <div className="flex flex-wrap items-center gap-3">
                <button type="button" onClick={() => update({ category: '', attrs: {} })} className="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-navy hover:underline">
                  <ArrowLeft size={16} aria-hidden /> All categories
                </button>
                <span className="inline-flex items-center gap-2 rounded-full bg-brand-navy-soft px-3 py-1 text-sm font-bold text-brand-navy">
                  {category && createElement(categoryIcon(category.icon), { size: 16, 'aria-hidden': true })}{category?.name ?? d.category}
                </span>
              </div>
              {fieldsQuery.isLoading ? <SkeletonGrid count={1} /> : fieldsQuery.error ? <ErrorState error={fieldsQuery.error} onRetry={() => fieldsQuery.refetch()} /> : (
                [...typeFields, ...intentFields].map((f) => (
                  <FieldInput key={f.key} field={f} label={f.step === 'intent' ? 'I want to' : f.label} value={d.attrs[f.key]} onChange={(v) => setAttr(f.key, v)} asked={isAsked(f)} error={showErrors && d.attrs[f.key] === undefined && isAsked(f)} />
                ))
              )}
            </div>
          )
        )}

        {d.step === 1 && (
          <div className="space-y-6">
            {detailFields.filter((f) => f.type !== 'boolean').map((f) => (
              <FieldInput key={f.key} field={f} value={d.attrs[f.key]} onChange={(v) => setAttr(f.key, v)} asked={isAsked(f)} error={showErrors && isAsked(f) && d.attrs[f.key] === undefined} />
            ))}
            {detailFields.some((f) => f.type === 'boolean') && (
              <div>
                <span className="mb-2 block text-sm font-bold text-brand-ink">Also</span>
                <div className="flex flex-wrap gap-2">
                  {detailFields.filter((f) => f.type === 'boolean').map((f) => <FieldInput key={f.key} field={f} value={d.attrs[f.key]} onChange={(v) => setAttr(f.key, v)} asked={false} />)}
                </div>
              </div>
            )}
            <div>
              <label htmlFor="post-title" className="mb-2 block text-sm font-bold text-brand-ink">Ad title<span className="text-brand-danger" aria-hidden> *</span></label>
              <input id="post-title" value={d.title} maxLength={TITLE_MAX} onChange={(e) => update({ title: e.target.value })} aria-describedby="post-title-hint" aria-required className={textInput} />
              <p id="post-title-hint" className="mt-1 flex justify-between text-xs text-brand-muted"><span>{isJob ? 'Mention the job role and key requirement, e.g. Front office assistant for Domlur clinic.' : 'Mention the key features, e.g. BHK and area, or brand and model.'}</span><span>{d.title.length}/{TITLE_MAX} (min {TITLE_MIN})</span></p>
            </div>
            <div>
              <label htmlFor="post-summary" className="mb-2 block text-sm font-bold text-brand-ink">Short summary <span className="font-normal text-brand-muted">(optional)</span></label>
              <input id="post-summary" value={d.summary} maxLength={280} onChange={(e) => update({ summary: e.target.value })} className={textInput} />
              <p className="mt-1 text-xs text-brand-muted">One line shown under the title. No phone numbers, emails or links.</p>
            </div>
            <div>
              <label htmlFor="post-desc" className="mb-2 block text-sm font-bold text-brand-ink">Description<span className="text-brand-danger" aria-hidden> *</span></label>
              <textarea id="post-desc" rows={5} value={d.description} maxLength={DESC_MAX} onChange={(e) => update({ description: e.target.value })} aria-required
                placeholder={isJob ? 'Describe the role, daily responsibilities, required skills, and work timings' : 'Describe what you are offering: condition, features, nearby places'} className={textInput} />
              <p className="mt-1 text-right text-xs text-brand-muted">{d.description.length}/{DESC_MAX}</p>
            </div>
          </div>
        )}

        {d.step === 2 && (
          priceFields.length === 0
            ? <p className="text-sm text-brand-muted">This category has no price to set. Continue to add photos.</p>
            : <div className="space-y-6">{priceFields.map((f) => (
                <FieldInput key={f.key} field={f} label={priceLabel(f, d.attrs)} value={d.attrs[f.key]} onChange={(v) => setAttr(f.key, v)} asked={isAsked(f)} error={showErrors && isAsked(f) && d.attrs[f.key] === undefined} />
              ))}</div>
        )}

        {d.step === 3 && (
          <div className="space-y-3">
            <p className="text-sm text-brand-muted">Ads with clear photos get far more replies. Photos and video are uploaded when you post, so keep this page open until then.</p>
            <PhotoGalleryField items={photos} onChange={setPhotos} errors={photoErrors} onErrors={setPhotoErrors} keepOne={false} />
            <VideoField value={video} onChange={setVideo} />
          </div>
        )}

        {d.step === 4 && (
          <div className="space-y-3">
            <label htmlFor="post-locality" className="block text-sm font-bold text-brand-ink">Area<span className="text-brand-danger" aria-hidden> *</span></label>
            <div className="relative">
              <MapPin size={18} aria-hidden className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-brand-muted" />
              <select id="post-locality" value={localityId ?? ''} onChange={(e) => update({ localityId: e.target.value ? Number(e.target.value) : null })} className={`${textInput} pl-10`}>
                <option value="">Choose an area</option>
                {cityLocalities.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
              </select>
            </div>
            <p className="text-xs text-brand-muted">{businessLocality ? `Your business is in ${businessLocality.name}. Change it if this ad is somewhere else in the city.` : 'Choose where customers will find this.'}</p>
            <div className="pt-3">
              <ListingPinPicker value={d.pin} onChange={(pin) => update({ pin })} id="post-pin"
                area={(() => { const l = cityLocalities.find((item) => item.id === localityId); return l?.lat != null && l?.lng != null ? { lat: Number(l.lat), lng: Number(l.lng) } : null; })()} />
            </div>
          </div>
        )}

        {d.step === 5 && (
          <div className="space-y-4">
            {businesses.length > 1 && (
              <div>
                <label htmlFor="post-business" className="mb-2 block text-sm font-bold text-brand-ink">Post as</label>
                <select id="post-business" value={vendor.id} onChange={(e) => update({ vendorId: Number(e.target.value), localityId: null })} className={textInput}>
                  {businesses.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                </select>
              </div>
            )}
            <div className="rounded-xl border border-brand-hairline bg-brand-canvas p-4">
              <p className="font-bold text-brand-ink">{vendor.name}</p>
              <p className="mt-0.5 text-sm text-brand-muted">{vendor.locality?.name ?? 'Bengaluru'} · {vendor.status === 'verified' ? 'Verified business' : vendor.status === 'submitted' ? 'Verification in progress' : `Business ${vendor.status}`}</p>
              <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                <div><dt className="text-xs font-semibold text-brand-muted">Phone</dt><dd className="text-brand-ink">{vendor.contact?.phone ?? 'Not added'}</dd></div>
                <div><dt className="text-xs font-semibold text-brand-muted">Email</dt><dd className="break-all text-brand-ink">{vendor.contact?.email ?? 'Not added'}</dd></div>
              </dl>
              <p className="mt-3 text-xs text-brand-muted">{isJob ? 'Job seekers see these as your HR contact after they unlock contact details. They never appear in the ad text.' : 'Customers see these after they unlock contact details. They never appear in the ad text.'}</p>
              <Link to="/vendor/profile" className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-brand-navy hover:underline"><Pencil size={14} aria-hidden /> Edit business profile</Link>
            </div>
            {!canPublish && (
              <Notice tone="amber" title="You can save this ad now and publish it later">
                {vendor.status !== 'verified' ? 'Your business must be verified before ads go live. ' : ''}
                {vendor.plan_state !== 'active' ? <>An active plan is needed to publish. <Link to="/vendor/billing" className="font-semibold underline">See plans</Link></> : null}
              </Notice>
            )}
          </div>
        )}

        {d.step === 6 && (
          <Review draft={d} category={category?.name ?? d.category} fields={fields} photos={photos} video={video}
            locality={cityLocalities.find((l) => l.id === localityId)?.name ?? businessLocality?.name ?? ''} business={vendor.name} onEdit={go} />
        )}

        {errors.length > 0 && (
          <ul role="alert" className="space-y-1 rounded-xl bg-brand-danger/10 p-3 text-sm font-semibold text-brand-danger">
            {errors.map((e) => <li key={e}>{e}</li>)}
          </ul>
        )}
        {post.isError && <Notice tone="red" title="Your ad was not posted">{errText(post.error)}</Notice>}

        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-brand-hairline pt-5">
          {d.step > 0 ? <button type="button" onClick={() => go(d.step - 1)} className={ghost}><ArrowLeft size={16} aria-hidden /> Back</button> : <span />}
          {d.step < STEPS.length - 1 ? (
            <button type="button" onClick={next} className={primary}>Next</button>
          ) : (
            <div className="flex flex-wrap gap-3">
              <button type="button" disabled={post.isPending} onClick={() => post.mutate(false)} className={ghost}>Save as draft</button>
              <button type="button" disabled={post.isPending || !canPublish || firstBlocked !== -1} onClick={() => post.mutate(true)} className={primary}>
                {post.isPending ? 'Posting…' : 'Post ad for review'}
              </button>
            </div>
          )}
        </div>
        <p className="text-center text-xs text-brand-muted">Your progress is saved on this device. Photos and video are kept only until you leave this page.</p>
      </div>
    </div>
  );
}

function Review({ draft, category, fields, photos, video, locality, business, onEdit }: {
  draft: Draft; category: string; fields: CategoryField[]; photos: GalleryItem[]; video: VideoChoice; locality: string; business: string; onEdit: (step: number) => void;
}) {
  const shownValue = (f: CategoryField) => {
    const v = draft.attrs[f.key];
    if (v === undefined || !fieldApplies(f, draft.attrs)) return null;
    const text = Array.isArray(v) ? v.join(', ') : v === true ? 'Yes' : f.type === 'number' && f.key.match(/price|rent|salary|deposit|maintenance|fee/) ? `₹${Number(v).toLocaleString('en-IN')}` : String(v);
    return { label: priceLabel(f, draft.attrs), text: f.unit ? `${text} ${f.unit}` : text, step: f.step ?? 'details' };
  };
  const rows = fields.map(shownValue).filter((r): r is NonNullable<ReturnType<typeof shownValue>> => r !== null);
  const section = (title: string, step: number, body: React.ReactNode) => (
    <section className="rounded-xl border border-brand-hairline p-4">
      <div className="mb-2 flex items-center justify-between gap-2">
        <h3 className="text-sm font-extrabold uppercase tracking-wide text-brand-muted">{title}</h3>
        <button type="button" onClick={() => onEdit(step)} className="inline-flex items-center gap-1 text-sm font-semibold text-brand-navy hover:underline"><Pencil size={14} aria-hidden /> Edit<span className="sr-only"> {title.toLowerCase()}</span></button>
      </div>
      {body}
    </section>
  );
  const list = (items: { label: string; text: string }[]) => (
    <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
      {items.map((r) => <div key={r.label}><dt className="text-xs font-semibold text-brand-muted">{r.label}</dt><dd className="text-brand-ink">{r.text}</dd></div>)}
    </dl>
  );

  return (
    <div className="space-y-4">
      {section('Category', 0, list([{ label: 'Category', text: category }, ...rows.filter((r) => r.step === 'type' || r.step === 'intent')]))}
      {section('Details', 1, (
        <div className="space-y-3">
          <p className="text-lg font-extrabold text-brand-ink">{draft.title}</p>
          {draft.summary && <p className="text-sm text-brand-charcoal">{draft.summary}</p>}
          {list(rows.filter((r) => r.step === 'details'))}
          <p className="whitespace-pre-line text-sm text-brand-charcoal">{draft.description}</p>
        </div>
      ))}
      {section(draft.category === 'jobs' ? 'Salary' : 'Price', 2, rows.some((r) => r.step === 'price') ? list(rows.filter((r) => r.step === 'price')) : <p className="text-sm text-brand-muted">{draft.category === 'jobs' ? 'No salary set' : 'No price'}</p>)}
      {section(video.kind === 'new' ? 'Photos and video' : 'Photos', 3, (
        <div className="space-y-3">
        <ul className="flex gap-2 overflow-x-auto">
          {photos.map((p, i) => p.kind === 'new' && (
            <li key={p.key} className="relative shrink-0">
              <img src={p.src} alt={`Photo ${i + 1}`} className="h-16 w-24 rounded-lg object-cover" />
              {i === 0 && <span className="absolute left-1 top-1 rounded bg-brand-navy px-1.5 text-xs font-bold text-white">Cover</span>}
            </li>
          ))}
        </ul>
        {video.kind === 'new' && <video src={video.src} controls playsInline aria-label="Your video" className="aspect-video w-full max-w-sm rounded-lg bg-black" />}
        </div>
      ))}
      {section('Location', 4, <p className="text-sm text-brand-ink">{locality}{draft.pin ? ' · exact pin set (shown to Premium customers only)' : ''}</p>)}
      {section('Business', 5, <p className="text-sm text-brand-ink">{business}</p>)}
    </div>
  );
}
