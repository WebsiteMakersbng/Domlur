import { createElement, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, ChevronRight, Heart, Share2 } from 'lucide-react';
import { marketplaceApi } from '@/api/marketplace';
import { ApiException } from '@/api/client';
import { ErrorState } from '@/components/directory/states';
import { AttributeValue } from '@/components/directory/AttributeValue';
import { OwnerCard } from '@/components/directory/OwnerCard';
import { ListingActions } from '@/components/directory/ListingActions';
import { useContactUnlock } from '@/components/directory/useContactUnlock';
import { ReportListing } from '@/components/directory/ReportListing';
import { ListingLocation } from '@/components/directory/ListingLocation';
import { SafetyTips } from '@/components/listing/ListingTrust';
import { categoryIcon } from '@/lib/categoryIcons';
import { ageLabel, catalogPhoto, catalogPhotos, factsLine, priceOf, readSaved, writeSaved } from '@/lib/catalogDisplay';
import type { CatalogListing } from '@/types/marketplace';
import { NotFound } from '@/pages/NotFound';
import { apiUrl } from '@/api/client';
import { ListingGallery } from '@/components/listing/ListingGallery';

const card = 'rounded-2xl border border-brand-hairline bg-brand-surface p-5';

function Photo({ listing, icon, className }: { listing: CatalogListing; icon: string | null | undefined; className: string }) {
  const photo = catalogPhoto(listing);
  return (
    <div className={`relative grid place-items-center overflow-hidden bg-gradient-to-br from-brand-navy-soft to-brand-amber-soft text-brand-navy ${className}`}>
      {photo ? <img src={photo.src} alt={photo.alt} className="absolute inset-0 h-full w-full object-cover" />
        : createElement(categoryIcon(icon), { size: 72, strokeWidth: 1.3, 'aria-hidden': true, className: 'opacity-70' })}
    </div>
  );
}

export function DirectoryListing() {
  const { categorySlug = '', listingSlug = '' } = useParams();
  const navigate = useNavigate();
  const [saved, setSaved] = useState(readSaved);
  const [shared, setShared] = useState(false);

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['marketplace', 'listing', listingSlug],
    queryFn: () => marketplaceApi.listing(listingSlug),
    retry: (count, err) => !(err instanceof ApiException && err.status === 404) && count < 2,
  });
  const category = useQuery({ queryKey: ['marketplace', 'category', categorySlug], queryFn: () => marketplaceApi.category(categorySlug), enabled: Boolean(data) });
  const similar = useQuery({
    queryKey: ['marketplace', 'similar', categorySlug, listingSlug],
    queryFn: () => marketplaceApi.listings({ category: categorySlug, per_page: 5 }),
    enabled: Boolean(data),
  });

  // One unlock state for the owner card and the Call button, so both always agree.
  const unlock = useContactUnlock(listingSlug, `/directory/${categorySlug}/${listingSlug}`);

  if (error instanceof ApiException && error.status === 404) return <NotFound />;

  const path = `/directory/${categorySlug}/${listingSlug}`;
  // The PG category's stored name is "PG / Rentals"; the site presents it as PG & Hostels everywhere else.
  const categoryName = categorySlug === 'pg-rentals' ? 'PG & Hostels' : data?.category.name ?? categorySlug;
  const icon = category.data?.category.icon;
  const others = (similar.data?.data ?? []).filter((item) => item.slug !== listingSlug).slice(0, 4);
  const liked = saved.includes(listingSlug);
  const toggleSaved = () => {
    const next = liked ? saved.filter((s) => s !== listingSlug) : [...saved, listingSlug];
    setSaved(next);
    writeSaved(next);
  };
  const share = async () => {
    const url = window.location.href;
    if (navigator.share) { try { await navigator.share({ title: data?.title, url }); } catch { /* cancelled */ } return; }
    try { await navigator.clipboard.writeText(url); setShared(true); setTimeout(() => setShared(false), 2000); } catch { /* clipboard blocked */ }
  };

  return (
    <div className="mx-auto max-w-7xl px-4 pb-24 pt-4 sm:px-6 lg:px-8">
      <button type="button" onClick={() => (window.history.length > 1 ? navigate(-1) : navigate(`/directory/${categorySlug}`))}
        className="inline-flex items-center gap-2 rounded-full border border-brand-hairline bg-brand-surface px-4 py-2 text-sm font-semibold text-brand-ink shadow-sm hover:bg-brand-canvas">
        <ArrowLeft size={16} aria-hidden /> Back
      </button>
      <nav aria-label="Breadcrumb" className="mt-3 flex flex-wrap items-center gap-1.5 text-sm text-brand-muted">
        <Link to="/" className="hover:underline">Home</Link><ChevronRight size={14} aria-hidden />
        <Link to="/directory" className="hover:underline">All categories</Link><ChevronRight size={14} aria-hidden />
        <Link to={`/directory/${categorySlug}`} className="hover:underline">{categoryName}</Link>
        {data?.locality && <><ChevronRight size={14} aria-hidden /><span aria-current="page" className="text-brand-ink">{data.locality.name}</span></>}
      </nav>

      {isLoading ? (
        <div aria-busy="true" className="mt-4 grid animate-pulse gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
          <span className="sr-only">Loading…</span>
          <div className="aspect-[16/10] rounded-2xl bg-brand-hairline" />
          <div className="h-80 rounded-2xl bg-brand-hairline" />
        </div>
      ) : error ? (
        <div className="mt-6"><ErrorState error={error} onRetry={() => refetch()} /></div>
      ) : data ? (() => {
        const price = priceOf(data);
        const facts = factsLine(data, 4).split(' · ').filter(Boolean);
        const where = [data.locality?.name, data.city?.name].filter(Boolean).join(', ') || 'Bengaluru';
        const summary = (
            <div className="space-y-4">
              <div className={`${card} shadow-sm`}>
                {price && <p className="text-3xl font-extrabold text-brand-ink">{price.amount}{price.unit && <span className="text-lg font-bold"> {price.unit}</span>}</p>}
                <h1 className="mt-2 text-2xl font-extrabold leading-snug text-brand-ink">{data.title}</h1>
                <p className="mt-1 text-sm text-brand-muted">{where}{ageLabel(data.published_at ?? data.refreshed_at) ? ` · ${ageLabel(data.published_at ?? data.refreshed_at)}` : ''}</p>
                <p className="mt-0.5 text-xs font-semibold uppercase tracking-wide text-brand-muted">Ad ID {data.id}</p>
                {facts.length > 0 && <ul className="mt-4 flex flex-wrap gap-2">{facts.map((f) => <li key={f} className="rounded-full bg-brand-navy-soft px-3 py-1 text-sm font-medium text-brand-navy">{f}</li>)}</ul>}
                <div className="mt-5"><ListingActions slug={data.slug} title={data.title} price={price} unlock={unlock} /></div>
                <div className="mt-4 flex items-center justify-between border-t border-brand-hairline pt-3 text-sm font-semibold">
                  <button type="button" onClick={toggleSaved} aria-pressed={liked} className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 hover:bg-brand-canvas">
                    <Heart size={17} aria-hidden className={liked ? 'fill-brand-navy text-brand-navy' : ''} /> {liked ? 'Saved' : 'Save'}
                  </button>
                  <button type="button" onClick={share} className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 hover:bg-brand-canvas">
                    <Share2 size={17} aria-hidden /> {shared ? 'Link copied' : 'Share'}
                  </button>
                </div>
              </div>
              <OwnerCard unlock={unlock} />
              <ReportListing slug={data.slug} listingPath={path} />
            </div>
          );
        return (
          <div className="mt-4 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
            {/* Photo, then one price card (after the photo on phones, a sticky right column on desktop), then details. */}
              <section aria-label="Photos" className="relative min-w-0 lg:col-start-1 lg:row-start-1">
                <ListingGallery photos={catalogPhotos(data)} icon={icon} />
                {data.video_url && (
                  <figure className="mt-4">
                    <video src={apiUrl(data.video_url)} controls playsInline preload="metadata" aria-label={`Video of ${data.title}`} className="aspect-video w-full rounded-2xl bg-black" />
                    <figcaption className="mt-1.5 text-xs text-brand-muted">Video from the business</figcaption>
                  </figure>
                )}
              </section>
            {/* The wrapper fills the photo and details rows, so the sticky card stops there instead of sliding over
                Similar listings (a grid item's sticky range is otherwise the whole grid). */}
            <div className="lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:self-stretch">
              <aside aria-label="Price and contact" className="lg:sticky lg:top-44">{summary}</aside>
            </div>
            <article className="min-w-0 space-y-6 lg:col-start-1 lg:row-start-2">

              {data.attributes.length > 0 && (
                <section aria-labelledby="details-h" className={card}>
                  <h2 id="details-h" className="text-xl font-extrabold text-brand-ink">Details</h2>
                  <dl className="mt-4 grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-3">
                    <div><dt className="text-xs text-brand-muted">Category</dt><dd className="font-semibold text-brand-ink">{categoryName}</dd></div>
                    {data.attributes.map((a) => (
                      <div key={a.key}><dt className="text-xs text-brand-muted">{a.label}</dt><dd className="font-semibold text-brand-ink"><AttributeValue attr={a} /></dd></div>
                    ))}
                  </dl>
                </section>
              )}

              {(data.summary || data.description) && (
                <section aria-labelledby="desc-h" className={card}>
                  <h2 id="desc-h" className="text-xl font-extrabold text-brand-ink">Description</h2>
                  {data.summary && <p className="mt-3 font-medium text-brand-charcoal">{data.summary}</p>}
                  {data.description && <p className="mt-2 whitespace-pre-line leading-relaxed text-brand-charcoal-soft">{data.description}</p>}
                </section>
              )}

              <ListingLocation listing={data} listingPath={path} where={where} />

              <SafetyTips />
            </article>

            {others.length > 0 && (
              <section aria-labelledby="similar-h" className="lg:col-span-2 lg:row-start-3">
                <h2 id="similar-h" className="mb-4 text-xl font-extrabold text-brand-ink">Similar listings</h2>
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                  {others.map((item) => {
                    const p = priceOf(item);
                    return (
                      <li key={item.id} className="overflow-hidden rounded-xl border border-brand-hairline bg-brand-surface shadow-sm">
                        <Link to={`/directory/${categorySlug}/${item.slug}`} className="block focus-visible:outline-2 focus-visible:outline-brand-navy">
                          <Photo listing={item} icon={icon} className="aspect-[5/3]" />
                          <div className="p-3">
                            {p && <p className="font-extrabold">{p.amount} <span className="text-xs font-normal">{p.unit}</span></p>}
                            <h3 className="mt-0.5 truncate font-bold text-brand-ink">{item.title}</h3>
                            <p className="mt-0.5 truncate text-sm text-brand-muted">{item.locality?.name ?? 'Bengaluru'}</p>
                          </div>
                        </Link>
                      </li>
                    );
                  })}
                </ul>
              </section>
            )}
          </div>
        );

      })() : null}
    </div>
  );
}
